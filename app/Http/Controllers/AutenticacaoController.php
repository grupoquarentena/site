<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ElevarSessao;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AutenticacaoController extends Controller
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function form(): View
    {
        return view('auth.entrar');
    }

    public function entrar(Request $request): RedirectResponse
    {
        $credenciais = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string'],
        ]);

        $correlacao = (string) Str::uuid();

        if (strlen($credenciais['password']) > 72 || ! Auth::attempt([
            'email' => fn (Builder $query) => $query->whereRaw('lower(email) = ?', [mb_strtolower(trim($credenciais['email']))]),
            'password' => $credenciais['password'],
            'ativo' => true,
            'pendente_ativacao' => false,
        ])) {
            $this->registrarRecusa($request, $correlacao, 'autenticacao.login.recusado');

            throw ValidationException::withMessages([
                'email' => 'Credenciais inválidas ou conta indisponível.',
            ]);
        }

        $usuario = $request->user();

        if (! $usuario?->pessoa?->ativo) {
            $this->registrarRecusa($request, $correlacao, 'autenticacao.login.recusado');
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Credenciais inválidas ou conta indisponível.',
            ]);
        }

        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario->id,
                'ator_tipo' => 'usuario',
                'correlacao_id' => $correlacao,
                'origem' => 'web',
                'modulo' => 'autenticacao',
                'acao' => 'autenticacao.login.aceito',
                'ip_origem' => $request->ip(),
                'user_agent' => $this->userAgent($request),
            ]);
        } catch (Throwable) {
            // Falha do evento obrigatório de login aceito: nenhuma sessão autenticada pode restar utilizável.
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Não foi possível concluir o login.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put('auth_versao', (int) $usuario->versao_autenticacao);

        return redirect()->intended(route('admin.inicio'));
    }

    public function sair(Request $request): RedirectResponse
    {
        $falhaAuditoria = false;
        $usuario = $request->user();
        $sessaoId = (string) $request->session()->get('elevacao_token', '');

        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario?->id,
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'autenticacao',
                'acao' => 'autenticacao.logout',
                'ip_origem' => $request->ip(),
                'user_agent' => $this->userAgent($request),
            ]);
        } catch (Throwable) {
            $falhaAuditoria = true;
        }

        // Encerrar elevação antes de invalidar a sessão; falha aqui não impede a retirada de poder.
        try {
            if ($sessaoId !== '') {
                app(ElevarSessao::class)->encerrarPorSessao($sessaoId, 'logout');
            }
        } catch (Throwable) {
            $falhaAuditoria = true;
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($falhaAuditoria) {
            $request->session()->flash('aviso', 'Saída concluída, mas o registro de auditoria falhou.');
        }

        return redirect()->route('publico.inicio');
    }

    private function registrarRecusa(Request $request, string $correlacao, string $acao): void
    {
        try {
            $this->auditoria->registrar([
                'ator_tipo' => 'sistema',
                'correlacao_id' => $correlacao,
                'origem' => 'web',
                'modulo' => 'autenticacao',
                'acao' => $acao,
                'ip_origem' => $request->ip(),
                'user_agent' => $this->userAgent($request),
            ]);
        } catch (Throwable) {
            // A recusa de login não pode depender da trilha.
        }
    }

    private function userAgent(Request $request): ?string
    {
        $agent = $request->userAgent();

        return $agent === null ? null : mb_substr($agent, 0, 512);
    }
}
