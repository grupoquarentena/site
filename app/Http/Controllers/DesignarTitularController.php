<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\ConflitoDesignacaoException;
use App\Funcionalidades\Servico\DesignarTitular;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class DesignarTitularController extends Controller
{
    public function __construct(
        private readonly DesignarTitular $designarTitular,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar('viewAny', DesignacaoServico::class);

        return view('admin.designacoes.index', [
            'designacoes' => $this->designarTitular->listar(),
            'pessoas' => Pessoa::query()->where('ativo', true)->orderBy('nome_exibicao')->limit(500)->get(['id', 'nome_exibicao']),
            'encargos' => Encargo::query()->where('ativo', true)->orderBy('id')->get(['id', 'codigo', 'nome', 'duracao_quantidade', 'duracao_unidade']),
        ]);
    }

    public function vagas(Request $request): View
    {
        $this->autorizar('viewAny', DesignacaoServico::class);

        return view('admin.designacoes.vagas', ['vagas' => $this->designarTitular->vagas()]);
    }

    public function show(Request $request, DesignacaoServico $designacao): View
    {
        $this->autorizar('view', $designacao);
        $designacao->load(['pessoa', 'encargo', 'substitui.pessoa']);

        return view('admin.designacoes.show', ['designacao' => $designacao]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->autorizar('create', DesignacaoServico::class);
        $dados = $request->validate([
            'pessoa_id' => ['required', 'integer', 'min:1'],
            'encargo_id' => ['required', 'integer', 'min:1'],
            'inicio' => ['required', 'date_format:Y-m-d'],
            'termino' => ['required', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'motivo' => ['required', 'string', 'max:500'],
            'decisao_ref' => ['required', 'string', 'max:200'],
            'substitui_id' => ['nullable', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $designacao = $this->designarTitular->criar($dados, $this->ator($request));
        } catch (ConflitoDesignacaoException $e) {
            return back()->withInput()->withErrors(['inicio' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['pessoa_id' => $e->getMessage()]);
        }

        return redirect()->route('admin.designacoes.show', $designacao)->with('status', 'Designação registrada e versionada.');
    }

    public function update(Request $request, DesignacaoServico $designacao): RedirectResponse
    {
        $this->autorizar('update', $designacao);
        $dados = $request->validate([
            'inicio' => ['required', 'date_format:Y-m-d'],
            'termino' => ['required', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'status' => ['required', 'in:ativo,concluido,entregue,destituido'],
            'motivo' => ['required', 'string', 'max:500'],
            'decisao_ref' => ['required', 'string', 'max:200'],
            'revisao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
            'pessoa_id' => ['prohibited'],
            'encargo_id' => ['prohibited'],
        ]);

        try {
            $this->designarTitular->atualizar($designacao->getKey(), $dados, (int) $dados['revisao'], $this->ator($request));
        } catch (ConflitoRevisaoException|ConflitoDesignacaoException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['revisao' => $e->getMessage()]);
        }

        return redirect()->route('admin.designacoes.show', $designacao)->with('status', 'Designação atualizada e versionada.');
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    /** @param  class-string|object  $alvo */
    private function autorizar(string $acao, string|object $alvo): void
    {
        $usuario = auth()->user();
        try {
            Gate::forUser($usuario)->authorize($acao, $alvo);
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($usuario);
            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'designacao.acesso.negado',
                'entidade' => 'designacoes_servico',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
