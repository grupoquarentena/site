<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\ConciliarMandatos;
use App\Jobs\ConciliarMandatos as ConciliarMandatosJob;
use App\Models\ConfirmacaoServico;
use App\Models\RegraServico;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ConciliarMandatosController extends Controller
{
    public function __construct(
        private readonly ConciliarMandatos $servico,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar($request);

        // Leitura de dados institucionais restritos é auditada sem conteúdo (fail-closed).
        $ator = $this->ator($request);
        $this->auditoria->registrar([
            'usuario_id' => $ator->getKey(),
            'ator_tipo' => 'usuario',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => 'web',
            'modulo' => 'servico',
            'acao' => 'manutencao.leitura_sensivel',
            'entidade' => 'confirmacoes_servico',
        ]);

        return view('admin.manutencao.index', [
            'regras' => $this->servico->listarRegras(),
            'confirmacoes' => $this->servico->listarConfirmacoes(),
            'designacoes' => $this->servico->designacoesElegiveis(),
        ]);
    }

    public function storeConfirmacao(Request $request): RedirectResponse
    {
        $this->autorizar($request);
        $dados = $request->validate([
            'designacao_id' => ['required', 'integer', 'min:1'],
            'regra_id' => ['required', 'integer', 'min:1'],
            'confirmador_ref' => ['required', 'string', 'max:200'],
            'referencia' => ['required', 'string', 'max:200'],
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $confirmacao = $this->servico->criarConfirmacao(
                (int) $dados['designacao_id'],
                (int) $dados['regra_id'],
                $dados['confirmador_ref'],
                $dados['referencia'],
                $dados['motivo'],
                $this->ator($request),
            );
        } catch (\InvalidArgumentException $e) {
            $texto = mb_strtolower($e->getMessage());
            $chave = match (true) {
                str_contains($texto, 'motivo') => 'motivo',
                str_contains($texto, 'referência') => 'referencia',
                str_contains($texto, 'confirmadora') || str_contains($texto, 'autoridade confirmadora') => 'confirmador_ref',
                default => 'designacao_id',
            };

            return back()->withInput()->withErrors([$chave => $e->getMessage()]);
        }

        ConciliarMandatosJob::dispatch((string) $confirmacao->correlacao_id)->afterCommit();

        return redirect()->route('admin.manutencao.index')->with('status', 'Confirmação registrada e encaminhada à manutenção (aplicação idempotente por job).');
    }

    public function patchRegra(Request $request, RegraServico $regra): RedirectResponse
    {
        $this->autorizar($request);
        $dados = $request->validate([
            'habilitada' => ['required', 'in:0,1'],
            'decisao_ref' => ['required', 'string', 'max:200'],
            'confirmo_ciencia' => ['required', 'in:1,on'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->servico->habilitarRegra(
                (int) $regra->getKey(),
                $dados['habilitada'] === '1',
                $dados['decisao_ref'],
                $request->boolean('confirmo_ciencia'),
                $this->ator($request),
            );
        } catch (\InvalidArgumentException $e) {
            $texto = mb_strtolower($e->getMessage());
            $chave = match (true) {
                str_contains($texto, 'decisão') => 'decisao_ref',
                str_contains($texto, 'ciência') => 'confirmo_ciencia',
                default => 'habilitada',
            };

            return back()->withInput()->withErrors([$chave => $e->getMessage()]);
        }

        return redirect()->route('admin.manutencao.index')->with('status', 'Regra atualizada e versionada.');
    }

    public function cancelar(Request $request, ConfirmacaoServico $confirmacao): RedirectResponse
    {
        $this->autorizar($request);
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->servico->cancelar((int) $confirmacao->getKey(), $dados['motivo'], $this->ator($request));
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()->route('admin.manutencao.index')->with('status', 'Confirmação cancelada antes de qualquer efeito.');
    }

    public function reprocessar(Request $request, ConfirmacaoServico $confirmacao): RedirectResponse
    {
        $this->autorizar($request);
        $resultado = $this->servico->processarConfirmacao((int) $confirmacao->getKey(), 'manutencao');

        return redirect()->route('admin.manutencao.index')->with(
            'status',
            $resultado === null
                ? 'Nada a aplicar: confirmação já processada, cancelada ou obsoleta (revalidação sob lock).'
                : 'Confirmação revalidada e aplicada uma única vez.'
        );
    }

    public function executar(Request $request): RedirectResponse
    {
        $this->autorizar($request);
        $totais = $this->servico->executarManutencao();

        return redirect()->route('admin.manutencao.index')->with(
            'status',
            'Manutenção executada: '.$totais['concluidas'].' mandato(s) concluído(s) por término e '.$totais['pendentes'].' confirmação(ões) processada(s).'
        );
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request): void
    {
        $usuario = $request->user();
        try {
            Gate::forUser($usuario)->authorize('manutencao');
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($usuario);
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
                'modulo' => 'servico',
                'acao' => 'manutencao.acesso.negado',
                'entidade' => 'manutencao',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
