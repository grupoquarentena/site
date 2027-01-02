<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\ConsultarExecucoes;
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

class DiagnosticoController extends Controller
{
    public function __construct(private readonly ConsultarExecucoes $servico, private readonly RegistrarAuditoria $auditoria) {}

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'viewAny');
        try {
            $this->auditoria->registrar([
                'usuario_id' => $request->user() instanceof Usuario ? $request->user()->getKey() : null,
                'ator_tipo' => $request->user() instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(), 'origem' => 'web', 'modulo' => 'comunicacao',
                'acao' => 'diagnostico.consultado', 'entidade' => 'diagnosticos',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a leitura de diagnóstico.');
        }
        $status = $request->query('status');
        $status = is_string($status) && $status !== '' ? $status : null;
        $pagina = max(1, (int) $request->query('pagina', 1));

        return response()->view('admin.diagnosticos', ['visao' => $this->servico->visao($status, $pagina)])
            ->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function executar(Request $request, string $acao): RedirectResponse
    {
        $mapa = ['reprocessar' => 'reprocessar', 'reconciliar' => 'reconciliar'];
        if (! isset($mapa[$acao])) {
            abort(404);
        }
        $this->autorizar($request, $mapa[$acao]);
        try {
            if ($acao === 'reprocessar') {
                $v = Validator::make($request->all(), ['mensagem_id' => ['required', 'integer', 'min:1'], 'papel' => ['prohibited'], 'poderes' => ['prohibited']]);
                if ($v->fails()) {
                    return back()->withErrors($v);
                }
                $d = $v->validated();
                $msg = $this->servico->reprocessar((int) $d['mensagem_id'], $this->ator($request));

                return redirect()->route('admin.diagnosticos.index')->with('status', 'Mensagem #'.$msg->getKey().' reenfileirada com a mesma intenção/chave; nenhum segundo envio foi criado.');
            }
            $v = Validator::make($request->all(), ['mensagem_id' => ['required', 'integer', 'min:1'], 'resultado' => ['required', 'in:nao_enviado,aceito'], 'evidencia_referencia' => ['required', 'string', 'min:3', 'max:200', 'regex:/^[A-Za-z0-9 ._:\/-]+$/'], 'papel' => ['prohibited'], 'poderes' => ['prohibited']]);
            if ($v->fails()) {
                return back()->withErrors($v);
            }
            $d = $v->validated();
            $msg = $this->servico->reconciliar((int) $d['mensagem_id'], (string) $d['resultado'], (string) $d['evidencia_referencia'], $this->ator($request));

            return redirect()->route('admin.diagnosticos.index')->with('status', 'Mensagem #'.$msg->getKey().' reconciliada como '.$msg->status.'; nenhum envio automático foi feito.');
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['mensagem_id' => $e->getMessage()]);
        } catch (\RuntimeException) {
            return back()->withErrors(['mensagem_id' => 'Falha ao processar a intervenção; o estado e a trilha foram preservados.']);
        } catch (AuthorizationException $e) {
            $this->negar($request, 'revalidacao:'.$acao, $e);
        }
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
            Gate::forUser($this->ator($request))->authorize('diagnostico.'.$acao);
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
                'acao' => 'diagnostico.acesso.negado', 'justificativa' => 'Ação: '.$acao, 'entidade' => 'diagnosticos',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a negativa de acesso.');
        }
        throw $e;
    }
}
