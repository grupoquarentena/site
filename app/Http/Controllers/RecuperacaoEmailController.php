<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ContaIndisponivelException;
use App\Funcionalidades\Identidade\RecuperarSenhaPorEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecuperacaoEmailController extends Controller
{
    public function __construct(
        private readonly RecuperarSenhaPorEmail $servico,
    ) {}

    public function form(): View
    {
        return view('auth.recuperar-senha', [
            'habilitada' => (bool) config('identidade.recuperacao_email_habilitada', true),
        ]);
    }

    public function solicitar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'email', 'max:254'],
        ]);
        if (! config('identidade.recuperacao_email_habilitada', true)) {
            return back()->withInput()->withErrors(['email' => 'Recuperação por e-mail indisponível por configuração operacional.']);
        }
        $this->servico->solicitar((string) $dados['email']);

        return back()->with('status', 'Se o e-mail estiver cadastrado em uma conta ativa, enviaremos as instruções para redefinir a senha.');
    }

    public function redefinirForm(Request $request, string $token): View
    {
        return view('auth.redefinir-senha', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function redefinir(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        try {
            $this->servico->redefinir(
                (string) $dados['email'],
                (string) $dados['token'],
                (string) $dados['password'],
                (string) $request->input('password_confirmation', ''),
            );
        } catch (ContaIndisponivelException $e) {
            abort(503, $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors(['password' => $e->getMessage()]);
        }

        return redirect()->route('entrar.form')->with('status', 'Senha redefinida. Entre com a nova senha.');
    }
}
