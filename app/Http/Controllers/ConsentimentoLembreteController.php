<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\ProgramarLembretes;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class ConsentimentoLembreteController extends Controller
{
    public function __construct(private readonly ProgramarLembretes $servico) {}

    public function index(Request $request): Response
    {
        $ator = $this->ator($request);

        return response()->view('account.consentimento-lembretes', [
            'consentimento' => $this->servico->consentimentoDoTitular($ator->pessoa),
            'telefoneCadastrado' => trim((string) ($ator->pessoa?->getAttribute('telefone_cipher') ?? '')) !== '',
        ])->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function salvar(Request $request): RedirectResponse
    {
        $ator = $this->ator($request);
        $v = Validator::make($request->all(), [
            'autorizado' => ['nullable', 'boolean'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);
        if ($v->fails()) {
            return back()->withErrors($v);
        }
        $d = $v->validated();
        try {
            $this->servico->registrarConsentimento((int) $ator->pessoa_id, (bool) ($d['autorizado'] ?? false), $ator);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        return redirect()->route('conta.consentimento-lembretes.index')->with('status', ($d['autorizado'] ?? false) ? 'Consentimento registrado pelo próprio titular.' : 'Consentimento retirado; lembretes privados serão suspensos na revalidação.');
    }

    private function ator(Request $request): Usuario
    {
        $u = $request->user();
        if (! $u instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $u;
    }
}
