<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\AdministrarRotina;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\GrupoMensagem;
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

class RotinaController extends Controller
{
    public function __construct(private readonly AdministrarRotina $servico, private readonly RegistrarAuditoria $auditoria) {}

    public function index(Request $request): Response
    {
        $ator = $this->ator($request);
        try {
            Gate::forUser($ator)->authorize('rotina.viewAny');
        } catch (AuthorizationException $e) {
            $this->negar($request, 'viewAny', $e);
        }
        try {
            $estado = $this->servico->estado($ator);
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'rotina.listada', 'entidade' => 'rotinas_programadas',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a leitura de rotinas.');
        }
        $estado['grupos'] = GrupoMensagem::query()->where('ativo', true)->where('finalidade', 'servico')->orderBy('id')->limit(100)->get()->map(fn (GrupoMensagem $g): array => ['id' => (int) $g->getKey(), 'nome' => (string) $g->nome])->all();

        return response()->view('admin.rotinas', ['estado' => $estado])
            ->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function executar(Request $request, string $acao): RedirectResponse
    {
        $mapa = ['agenda' => 'editarAgenda', 'modelo' => 'editarModelo', 'destino' => 'editarDestino', 'habilitar' => 'habilitar', 'disparar' => 'disparar'];
        if (! isset($mapa[$acao])) {
            abort(404);
        }
        $ator = $this->ator($request);
        $v = Validator::make($request->all(), [
            'chave' => ['required', 'string', 'max:80'], 'revisao_esperada' => ['required', 'integer', 'min:0'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'], 'dono_modulo' => ['prohibited'],
        ]);
        if ($v->fails()) {
            return back()->withErrors($v);
        }
        $d = $v->validated();
        $rotina = RotinaProgramada::query()->where('chave', (string) $d['chave'])->first();
        if (! $rotina instanceof RotinaProgramada) {
            return back()->withErrors(['chave' => 'Rotina não encontrada no catálogo do servidor.']);
        }
        try {
            Gate::forUser($ator)->authorize('rotina.'.$mapa[$acao], $rotina);
        } catch (AuthorizationException $e) {
            $this->negar($request, $mapa[$acao], $e);
        }
        try {
            $dados = match ($acao) {
                'agenda' => ['antecedencia_minutos' => $request->input('antecedencia_minutos'), 'dias_aviso' => $request->input('dias_aviso')],
                'modelo' => ['modelo_chave' => $request->input('modelo_chave')],
                'destino' => ['grupo_id' => $request->input('grupo_id')],
                'habilitar' => ['ativo' => filter_var($request->input('ativo'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)],
                'disparar' => [],
            };
            if ($acao === 'agenda') {
                $dados = array_filter($dados, fn ($valor): bool => $valor !== null && $valor !== '');
            }
            $this->servico->alterar((string) $d['chave'], $mapa[$acao], $dados, (int) $d['revisao_esperada'], $ator);
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['rotina' => $e->getMessage()]);
        } catch (AuthorizationException $e) {
            $this->negar($request, 'revalidacao:'.$mapa[$acao], $e);
        } catch (Throwable) {
            return back()->withErrors(['rotina' => 'Falha ao aplicar a ação; o estado e a trilha foram preservados.']);
        }

        return redirect()->route('admin.rotinas.index')->with('status', 'Ação aplicada e versionada; flag revalidada também em envio pendente.');
    }

    private function ator(Request $request): Usuario
    {
        $u = $request->user();
        if (! $u instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $u;
    }

    private function negar(Request $request, string $acao, AuthorizationException $e): never
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $request->user() instanceof Usuario ? $request->user()->getKey() : null,
                'ator_tipo' => $request->user() instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(), 'origem' => 'web', 'modulo' => 'comunicacao',
                'acao' => 'rotina.acesso.negado', 'justificativa' => 'Ação: '.$acao, 'entidade' => 'rotinas_programadas',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a negativa de acesso.');
        }
        throw $e;
    }
}
