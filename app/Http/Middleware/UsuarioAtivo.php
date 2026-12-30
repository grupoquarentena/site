<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class UsuarioAtivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario || ! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return $this->derrubar($request);
        }

        $versaoSessao = $request->session()->get('auth_versao');
        if ($versaoSessao === null) {
            $request->session()->put('auth_versao', (int) $usuario->versao_autenticacao);
        } elseif ((int) $versaoSessao !== (int) $usuario->versao_autenticacao) {
            return $this->derrubar($request);
        }

        return $next($request);
    }

    private function derrubar(Request $request): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('entrar.form');
    }
}
