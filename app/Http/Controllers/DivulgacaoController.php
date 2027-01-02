<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\ProgramarDivulgacao;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class DivulgacaoController extends Controller
{
    public function __construct(private readonly ProgramarDivulgacao $servico, private readonly RegistrarAuditoria $auditoria) {}

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'viewAny');
        try {
            $this->auditoria->registrar([
                'usuario_id' => $request->user() instanceof Usuario ? $request->user()->getKey() : null,
                'ator_tipo' => $request->user() instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(), 'origem' => 'web', 'modulo' => 'comunicacao',
                'acao' => 'divulgacao.listada', 'entidade' => 'rotinas_programadas',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a leitura administrativa.');
        }

        return response()->view('admin.divulgacoes', ['estado' => $this->servico->estadoSanitizado()])
            ->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function executar(Request $request, string $acao): RedirectResponse
    {
        $mapa = ['antecedencia' => 'editarAgenda', 'destino' => 'editarDestino', 'modelo' => 'editarModelo', 'habilitar' => 'habilitar', 'desabilitar' => 'habilitar'];
        if (! isset($mapa[$acao])) {
            abort(404);
        }
        $this->autorizar($request, $mapa[$acao]);
        try {
            return match ($acao) {
                'antecedencia' => $this->antecedencia($request),
                'destino' => $this->destino($request),
                'modelo' => $this->modelo($request),
                'habilitar' => $this->habilitar($request, true),
                default => $this->habilitar($request, false),
            };
        } catch (AuthorizationException $e) {
            $this->negar($request, 'revalidacao:'.$acao, $e);
        }
    }

    private function antecedencia(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), ['antecedencia_minutos' => ['required', 'integer', 'min:1', 'max:1440'], 'versao_esperada' => ['required', 'integer', 'min:0'], 'papel' => ['prohibited'], 'poderes' => ['prohibited']]);
        if ($v->fails()) {
            return back()->withErrors($v)->withInput($request->only(['antecedencia_minutos', 'versao_esperada']));
        }
        $d = $v->validated();
        try {
            $this->servico->configurarAntecedencia((int) $d['antecedencia_minutos'], (int) $d['versao_esperada'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['antecedencia_minutos' => $e->getMessage()]);
        }

        return redirect()->route('admin.divulgacoes.index')->with('status', 'Antecedência salva; alterações de agenda/canal/modelo são separadas e não ativam a rotina.');
    }

    private function destino(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), ['grupo_id' => ['required', 'integer', 'min:1'], 'versao_esperada' => ['required', 'integer', 'min:0'], 'papel' => ['prohibited'], 'poderes' => ['prohibited']]);
        if ($v->fails()) {
            return back()->withErrors($v);
        }
        $d = $v->validated();
        try {
            $this->servico->configurarDestino((int) $d['grupo_id'], (int) $d['versao_esperada'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['grupo_id' => $e->getMessage()]);
        }

        return redirect()->route('admin.divulgacoes.index')->with('status', 'Destino de grupo de serviço salvo; nenhum contato ou Zoom é exibido.');
    }

    private function modelo(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), ['modelo_chave' => ['required', 'string', 'max:80'], 'versao_esperada' => ['required', 'integer', 'min:0'], 'papel' => ['prohibited'], 'poderes' => ['prohibited']]);
        if ($v->fails()) {
            return back()->withErrors($v);
        }
        $d = $v->validated();
        try {
            $this->servico->configurarModelo((string) $d['modelo_chave'], (int) $d['versao_esperada'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['modelo_chave' => $e->getMessage()]);
        }

        return redirect()->route('admin.divulgacoes.index')->with('status', 'Modelo aprovado salvo para divulgação; conteúdo será renderizado somente com dados publicáveis da ocorrência.');
    }

    private function habilitar(Request $request, bool $habilitar): RedirectResponse
    {
        $v = Validator::make($request->all(), ['versao_esperada' => ['required', 'integer', 'min:0']]);
        if ($v->fails()) {
            return back()->withErrors($v);
        }
        $d = $v->validated();
        try {
            $this->servico->habilitar($habilitar, (int) $d['versao_esperada'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['habilitar' => $e->getMessage()]);
        }

        return redirect()->route('admin.divulgacoes.index')->with('status', $habilitar ? 'Divulgação habilitada; a varredura agenda somente ocorrências na janela exata, sem acervo atrasado.' : 'Divulgação desabilitada; avisos pendentes serão suspensos na revalidação.');
    }

    private function ator(Request $request): Usuario
    {
        $u = $request->user();
        if (! $u instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $u;
    }

    private function autorizar(Request $request, string $acao): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize('divulgacao.'.$acao);
        } catch (AuthorizationException $e) {
            $this->negar($request, $acao, $e);
        }
    }

    private function negar(Request $request, string $acao, AuthorizationException $e): never
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $request->user() instanceof Usuario ? $request->user()->getKey() : null,
                'ator_tipo' => $request->user() instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(), 'origem' => 'web', 'modulo' => 'comunicacao',
                'acao' => 'divulgacao.acesso.negado', 'justificativa' => 'Ação: '.$acao, 'entidade' => 'rotinas_programadas',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a negativa de acesso.');
        }
        throw $e;
    }
}
