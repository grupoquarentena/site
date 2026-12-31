<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\ManterConfiguracao;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Configuracao;
use App\Models\ReferenciaPublica;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class ConfiguracaoController extends Controller
{
    public function __construct(
        private readonly ManterConfiguracao $manterConfiguracao,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar($request, 'viewAny');

        return view('admin.configuracao', [
            'chaves' => ManterConfiguracao::CHAVES,
            'atuais' => $this->manterConfiguracao->atuais(),
            'referencias' => $this->manterConfiguracao->referencias(),
            'hosts' => config('comunicacao.hosts_permitidos', []),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'update');
        $dados = $request->validate([
            'chave' => ['required', 'string', Rule::in(array_keys(ManterConfiguracao::CHAVES))],
            'valor' => ['required', 'string', 'max:2000'],
            'versao' => ['required', 'integer', 'min:0'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $configuracao = $this->manterConfiguracao->salvar(
                $dados['chave'],
                $dados['valor'],
                (int) $dados['versao'],
                $this->ator($request),
            );
        } catch (ConflitoRevisaoException $e) {
            return back()->withInput($request->except(['papel', 'poderes']))->withErrors(['valor' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput($request->except(['papel', 'poderes']))->withErrors(['valor' => $e->getMessage()]);
        }

        return redirect()->route('admin.configuracao.index')->with(
            'status',
            'Configuração salva ('.$configuracao->chave.', versão '.$configuracao->versao.'). Prévia sanitizada abaixo.'
        );
    }

    public function storeReferencia(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'createReferencia');
        $dados = $request->validate([
            'rotulo' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:500'],
            'classificacao' => ['required', 'in:publica,restrita,privada'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $referencia = $this->manterConfiguracao->salvarReferencia(
                $dados['rotulo'],
                $dados['url'],
                $dados['classificacao'],
                $this->ator($request),
            );
        } catch (\InvalidArgumentException $e) {
            $chave = str_contains(mb_strtolower($e->getMessage()), 'rótulo') ? 'rotulo' : 'url';

            return back()->withInput($request->except(['papel', 'poderes']))->withErrors([$chave => $e->getMessage()]);
        }

        return redirect()->route('admin.configuracao.index')->with(
            'status',
            'Referência pública registrada (#'.$referencia->getKey().', classificação '.$referencia->classificacao.').'
        );
    }

    public function revogarReferencia(Request $request, ReferenciaPublica $referencia): RedirectResponse
    {
        $this->autorizar($request, 'revogarReferencia');

        try {
            $this->manterConfiguracao->revogarReferencia((int) $referencia->getKey(), $this->ator($request));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['referencia' => $e->getMessage()]);
        }

        return redirect()->route('admin.configuracao.index')->with('status', 'Referência revogada; sai da próxima renderização pública imediatamente.');
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, string $acao): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize($acao, Configuracao::class);
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($request->user());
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
                'modulo' => 'comunicacao',
                'acao' => 'configuracao.acesso.negado',
                'entidade' => 'configuracoes',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
