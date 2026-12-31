<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\DelegacaoIndisponivelException;
use App\Funcionalidades\Identidade\DelegarCapacidade;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\PermissaoUsuario;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class DelegarCapacidadeController extends Controller
{
    public function __construct(
        private readonly DelegarCapacidade $servico,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar($request, 'viewAny');

        return view('admin.delegacoes.index', [
            'delegacoes' => $this->servico->listar(),
            'permissoes' => $this->servico->permissoesDisponiveis(),
            'destinatarios' => $this->servico->destinatariosDisponiveis(),
            'habilitada' => $this->servico->habilitada(),
            'permitidas' => $this->servico->capacidadesPermitidas(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'create');
        $dados = $request->validate([
            'usuario_id' => ['required', 'integer', 'min:1'],
            'permissao_chave' => ['required', 'string', 'max:80'],
            'inicio' => ['required', 'date_format:Y-m-d'],
            'termino' => ['required', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'escopo' => ['required', 'string', 'max:200'],
            'motivo' => ['required', 'string', 'max:500'],
            'confirmo_ciencia' => ['required', 'in:1,on'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->servico->criar(
                (int) $dados['usuario_id'],
                $dados['permissao_chave'],
                $dados['inicio'],
                $dados['termino'],
                $dados['escopo'],
                $dados['motivo'],
                $request->boolean('confirmo_ciencia'),
                $this->ator($request),
            );
        } catch (DelegacaoIndisponivelException $e) {
            abort(503, $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            $texto = mb_strtolower($e->getMessage());
            $chave = match (true) {
                str_contains($texto, 'motivo') => 'motivo',
                str_contains($texto, 'escopo') => 'escopo',
                str_contains($texto, 'ciência') => 'confirmo_ciencia',
                str_contains($texto, 'data') || str_contains($texto, 'término') => 'inicio',
                str_contains($texto, 'destinatário') => 'usuario_id',
                default => 'permissao_chave',
            };

            return back()->withInput()->withErrors([$chave => $e->getMessage()]);
        }

        return redirect()->route('admin.delegacoes.index')->with('status', 'Delegação excepcional concedida dentro do escopo e prazo (origem identificável na trilha).');
    }

    public function revogar(Request $request, PermissaoUsuario $delegacao): RedirectResponse
    {
        $this->autorizar($request, 'revogar', $delegacao);
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->servico->revogar((int) $delegacao->getKey(), $dados['motivo'], $this->ator($request));
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()->route('admin.delegacoes.index')->with('status', 'Delegação revogada; capacidades delegadas negadas imediatamente (histórico preservado).');
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, string $acao, mixed $alvo = PermissaoUsuario::class): void
    {
        $usuario = $request->user();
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
                'modulo' => 'identidade',
                'acao' => 'delegacao.acesso.negado',
                'entidade' => 'permissoes_usuario',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
