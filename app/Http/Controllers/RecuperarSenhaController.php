<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\ContaIndisponivelException;
use App\Funcionalidades\Identidade\RecuperarSenha;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class RecuperarSenhaController extends Controller
{
    public function __construct(
        private readonly RecuperarSenha $recuperarSenha,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function form(Request $request, Usuario $usuario): View
    {
        $this->autorizar($request, $usuario);

        return view('admin.recuperacao.index', [
            'conta' => $usuario->load('pessoa'),
            'habilitado' => (bool) config('identidade.contas_habilitadas', false),
        ]);
    }

    public function store(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->autorizar($request, $usuario);
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'confirmou_destinatario' => ['required', 'in:1,on'],
            'revisao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->recuperarSenha->redefinir(
                $usuario->getKey(),
                $dados['password'],
                $dados['motivo'],
                $request->boolean('confirmou_destinatario'),
                (int) $dados['revisao'],
                $this->ator($request),
            );
        } catch (ContaIndisponivelException $e) {
            abort(503, $e->getMessage());
        } catch (ConflitoRevisaoException $e) {
            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors(['revisao' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            $mensagem = mb_strtolower($e->getMessage());
            $chave = match (true) {
                str_contains($mensagem, 'senha') => 'password',
                str_contains($mensagem, 'motivo') => 'motivo',
                str_contains($mensagem, 'destinat') => 'confirmou_destinatario',
                str_contains($mensagem, 'inativa') || str_contains($mensagem, 'inexistente') => 'conta',
                default => 'conta',
            };

            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors([$chave => $e->getMessage()]);
        }

        if ($request->user()?->getKey() === $usuario->getKey()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('entrar.form')->with('status', 'Senha redefinida. Entre novamente com a nova senha.');
        }

        return redirect()->route('admin.contas.index', ['q' => (string) $usuario->pessoa->nome_exibicao])
            ->with('status', 'Senha redefinida e sessões anteriores invalidadas.');
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, Usuario $alvo): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize('redefinir-senha', $alvo);
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($request->user(), $alvo);
            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario, Usuario $alvo): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'recuperacao.acesso.negado',
                'entidade' => 'usuarios',
                'entidade_id' => (string) $alvo->getKey(),
                'justificativa' => 'Tentativa de redefinir senha sem autoridade vigente.',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
