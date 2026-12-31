<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\EncargoEmUsoException;
use App\Funcionalidades\Servico\ManterEncargo;
use App\Models\Encargo;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ManterEncargoController extends Controller
{
    public function __construct(
        private readonly ManterEncargo $manterEncargo,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar('viewAny', Encargo::class);

        return view('admin.encargos.index', ['encargos' => $this->manterEncargo->listar()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->autorizar('create', Encargo::class);
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:20'],
            'nome' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'in:mesa,moderacao'],
            'responsabilidades' => ['required', 'string', 'max:2000'],
            'duracao_quantidade' => ['required', 'integer', 'min:1', 'max:60'],
            'duracao_unidade' => ['required', 'in:mes,ano'],
            'decisao_ref' => ['required', 'string', 'max:200'],
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->manterEncargo->criar($dados, $this->ator($request));
        } catch (\InvalidArgumentException $e) {
            $texto = mb_strtolower($e->getMessage());
            $chave = match (true) {
                str_contains($texto, 'motivo') => 'motivo',
                str_contains($texto, 'decis') => 'decisao_ref',
                default => 'codigo',
            };

            return back()->withInput()->withErrors([$chave => $e->getMessage()]);
        }

        return redirect()->route('admin.encargos.index')->with('status', 'Encargo criado e versionado.');
    }

    public function update(Request $request, Encargo $encargo): RedirectResponse
    {
        $this->autorizar('update', $encargo);
        $dados = $request->validate([
            'nome' => ['sometimes', 'string', 'max:120'],
            'responsabilidades' => ['sometimes', 'string', 'max:2000'],
            'duracao_quantidade' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'duracao_unidade' => ['sometimes', 'in:mes,ano'],
            'ativo' => ['sometimes', 'boolean'],
            'decisao_ref' => ['required', 'string', 'max:200'],
            'motivo' => ['required', 'string', 'max:500'],
            'confirmo_impacto' => ['nullable', 'boolean'],
            'revisao' => ['required', 'integer', 'min:1'],
            'codigo' => ['prohibited'],
            'tipo' => ['prohibited'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->manterEncargo->atualizar(
                $encargo->getKey(),
                $dados,
                (int) $dados['revisao'],
                $this->ator($request),
                $request->boolean('confirmo_impacto'),
            );
        } catch (ConflitoRevisaoException $e) {
            return back()->withInput()->withErrors(['revisao' => $e->getMessage()]);
        } catch (EncargoEmUsoException $e) {
            return back()->withInput()->withErrors(['ativo' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            $chave = str_contains(mb_strtolower($e->getMessage()), 'impacto') ? 'confirmo_impacto' : 'decisao_ref';

            return back()->withInput()->withErrors([$chave => $e->getMessage()]);
        }

        return redirect()->route('admin.encargos.index')->with('status', 'Encargo atualizado e versionado.');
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
                'acao' => 'encargo.acesso.negado',
                'entidade' => 'encargos',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
