<?php

namespace App\Http\Middleware;

use App\Funcionalidades\Identidade\ContextoElevacao;
use App\Funcionalidades\Identidade\ElevarSessao;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class UsuarioAtivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario || ! $usuario->ativo || $usuario->pendente_ativacao || ! $usuario->pessoa?->ativo) {
            return $this->derrubar($request);
        }

        $versaoSessao = $request->session()->get('auth_versao');
        if ($versaoSessao === null || (int) $versaoSessao !== (int) $usuario->versao_autenticacao) {
            return $this->derrubar($request);
        }

        // Resolve a elevação excepcional da sessão (token) para esta requisição; sem token não há contexto elevado.
        $contexto = app(ContextoElevacao::class);
        $contexto->limpar();
        $token = (string) $request->session()->get('elevacao_token', '');
        if ($token !== '') {
            try {
                $contexto->definir(app(ElevarSessao::class)->contextoElevado($usuario, $token));
            } catch (\Throwable) {
                $contexto->limpar();
            }
        }

        return $next($request);
    }

    private function derrubar(Request $request): Response
    {
        app(ContextoElevacao::class)->limpar();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('entrar.form');
    }
}
