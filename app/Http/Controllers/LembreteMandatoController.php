<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\ProgramarLembretes;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class LembreteMandatoController extends Controller
{
    public function __construct(private readonly ProgramarLembretes $servico, private readonly RegistrarAuditoria $auditoria) {}

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'viewAny');

        return response()->view('admin.lembretes', ['estado' => $this->servico->estadoSanitizado()])
            ->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function executar(Request $request, string $acao): RedirectResponse
    {
        $mapa = ['configurar' => 'configurar', 'habilitar' => 'habilitar', 'desabilitar' => 'habilitar', 'consentimento' => 'configurar'];
        if (! isset($mapa[$acao])) {
            abort(404);
        }
        $this->autorizar($request, $mapa[$acao]);
        try {
            return match ($acao) {
                'configurar' => $this->configurar($request),
                'consentimento' => $this->consentimento($request),
                'habilitar' => $this->habilitar($request, true),
                default => $this->habilitar($request, false),
            };
        } catch (AuthorizationException $e) {
            $this->negar($request, 'revalidacao:'.$acao, $e);
        }
    }

    private function configurar(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'marcos' => ['required', 'string', 'max:120'],
            'grupo_id' => ['nullable', 'integer', 'min:1'],
            'contato_operacional' => ['nullable', 'boolean'],
            'contato_autorizado' => ['nullable', 'boolean'],
            'modelo_chave' => ['required', 'string', 'max:80'],
            'versao_esperada' => ['required', 'integer', 'min:0'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);
        if ($v->fails()) {
            return back()->withErrors($v)->withInput($request->only(['marcos', 'grupo_id', 'modelo_chave', 'versao_esperada']));
        }
        $d = $v->validated();
        $marcos = array_map('intval', array_filter(array_map('trim', explode(',', (string) $d['marcos'])), fn ($x) => $x !== ''));
        try {
            $this->servico->configurar($marcos, isset($d['grupo_id']) ? (int) $d['grupo_id'] : null, (bool) ($d['contato_operacional'] ?? false), (bool) ($d['contato_autorizado'] ?? false), (string) $d['modelo_chave'], (int) $d['versao_esperada'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['marcos' => $e->getMessage()])->withInput($request->only(['marcos', 'grupo_id', 'modelo_chave', 'versao_esperada']));
        }

        return redirect()->route('admin.lembretes.index')->with('status', 'Configuração salva; rotina continua no estado anterior até habilitação explícita. Nenhum contato é exibido.');
    }

    private function consentimento(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'pessoa_id' => ['required', 'integer', 'min:1'],
            'autorizado' => ['nullable', 'boolean'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);
        if ($v->fails()) {
            return back()->withErrors($v);
        }
        $d = $v->validated();
        try {
            $this->servico->registrarConsentimento((int) $d['pessoa_id'], (bool) ($d['autorizado'] ?? false), $this->ator($request));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['pessoa_id' => $e->getMessage()]);
        }

        return redirect()->route('admin.lembretes.index')->with('status', 'Consentimento operacional individual registrado de forma versionada; contato e telefone não são exibidos.');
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

        return redirect()->route('admin.lembretes.index')->with('status', $habilitar ? 'Rotina habilitada; marcos vencidos hoje serão programados no próximo ciclo sem avalanche retroativa.' : 'Rotina desabilitada; intenções pendentes serão revalidadas e suspensas antes do envio.');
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
            Gate::forUser($this->ator($request))->authorize($acao, RotinaProgramada::class);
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
                'acao' => 'lembrete.acesso.negado', 'justificativa' => 'Ação: '.$acao, 'entidade' => 'rotinas_programadas',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a negativa de acesso.');
        }
        throw $e;
    }
}
