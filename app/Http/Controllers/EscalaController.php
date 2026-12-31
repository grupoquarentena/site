<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\GerirEscala;
use App\Models\Encargo;
use App\Models\OcorrenciaReuniao;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class EscalaController extends Controller
{
    public function __construct(
        private readonly GerirEscala $escala,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar($request, 'escala.viewAny');
        $dados = $request->validate([
            'data' => ['nullable', 'string', 'date_format:Y-m-d'],
            'encargo_id' => ['nullable', 'integer'],
        ]);

        return view('admin.escalas', [
            'ocorrencias' => $this->escala->ocorrencias($dados['data'] ?? null, isset($dados['encargo_id']) ? (int) $dados['encargo_id'] : null),
            'filtros' => $dados,
            'encargos' => Encargo::query()->orderBy('codigo')->get(),
        ]);
    }

    public function show(Request $request, OcorrenciaReuniao $ocorrencia): View
    {
        $this->autorizar($request, 'escala.viewOcorrencia', $ocorrencia);
        $relacao = $this->escala->relacao((int) $ocorrencia->getKey());
        $usuario = $this->ator($request);

        return view('admin.escala', [
            'relacao' => $relacao,
            'podeGerir' => Gate::forUser($usuario)->allows('escala.substituir'),
            'podeAlternar' => Gate::forUser($usuario)->allows('escala.alternar', $relacao['ocorrencia']),
            'designacoes' => Gate::forUser($usuario)->allows('escala.substituir') ? $this->escala->designacoesElegiveis((int) $ocorrencia->getKey()) : collect(),
        ]);
    }

    /** PUT /admin/ocorrencias/{ocorrencia}/escala — escala inicial da dupla (gestor). */
    public function atualizar(Request $request, OcorrenciaReuniao $ocorrencia): RedirectResponse
    {
        $this->autorizar($request, 'escala.substituir');
        $dados = $request->validate([
            'designacao_fala_id' => ['required', 'integer'],
            'designacao_chat_id' => ['required', 'integer'],
            'aptidao_fala_ref' => ['required', 'string', 'max:200'],
            'aptidao_chat_ref' => ['required', 'string', 'max:200'],
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->escala->escalar(
            (int) $ocorrencia->getKey(), (int) $dados['designacao_fala_id'], (int) $dados['designacao_chat_id'],
            $dados['aptidao_fala_ref'], $dados['aptidao_chat_ref'], $dados['motivo'], $this->ator($request),
        ), 'Dupla escalada (fala e chat) com trilha.', ['ocorrencia' => $ocorrencia], $request);
    }

    /** POST /admin/ocorrencias/{ocorrencia}/escala/alternar — permuta atômica fala↔chat. */
    public function alternar(Request $request, OcorrenciaReuniao $ocorrencia): RedirectResponse
    {
        $this->autorizar($request, 'escala.alternar', $ocorrencia);
        $dados = $request->validate([
            'versao_fala' => ['required', 'integer', 'min:1'],
            'versao_chat' => ['required', 'integer', 'min:1'],
            'motivo' => ['nullable', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->escala->alternar(
            (int) $ocorrencia->getKey(), (int) $dados['versao_fala'], (int) $dados['versao_chat'],
            $dados['motivo'] ?? null, $this->ator($request),
        ), 'Funções permutadas (fala↔chat) atomicamente.', ['ocorrencia' => $ocorrencia], $request);
    }

    /** POST /admin/ocorrencias/{ocorrencia}/escala/substituir — substituição isolada de um integrante/função (gestor). */
    public function substituir(Request $request, OcorrenciaReuniao $ocorrencia): RedirectResponse
    {
        $this->autorizar($request, 'escala.substituir');
        $dados = $request->validate([
            'funcao' => ['required', 'in:fala,chat'],
            'designacao_servico_id' => ['required', 'integer'],
            'aptidao_ref' => ['required', 'string', 'max:200'],
            'versao' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->escala->substituir(
            (int) $ocorrencia->getKey(), $dados['funcao'], (int) $dados['designacao_servico_id'],
            $dados['aptidao_ref'], (int) $dados['versao'], $dados['motivo'], $this->ator($request),
        ), 'Integrante substituído preservando a outra função e o histórico.', ['ocorrencia' => $ocorrencia], $request);
    }

    /** @param array<string, mixed> $params @return RedirectResponse */
    private function executar(callable $acao, string $sucesso, array $params, Request $request): RedirectResponse
    {
        try {
            $acao();
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withInput($request->except(['papel', 'poderes']))->withErrors(['escala' => $e->getMessage()]);
        }

        return redirect()->route('admin.escalas.show', $params['ocorrencia'])->with('status', $sucesso);
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, string $habilidade, mixed $argumento = null): void
    {
        try {
            if ($argumento !== null) {
                Gate::forUser($this->ator($request))->authorize($habilidade, $argumento);
            } else {
                Gate::forUser($this->ator($request))->authorize($habilidade);
            }
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($request->user(), $argumento instanceof OcorrenciaReuniao ? (int) $argumento->getKey() : null);
            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario, ?int $ocorrenciaId = null): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'escala',
                'acao' => 'escala.acesso.negado',
                'entidade' => 'escalas_reuniao',
                'entidade_id' => $ocorrenciaId !== null ? (string) $ocorrenciaId : null,
            ]);
        } catch (Throwable) {
            // negativa não depende da trilha
        }
    }
}
