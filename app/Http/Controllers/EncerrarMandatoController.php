<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\EncerramentoIndisponivelException;
use App\Funcionalidades\Servico\EncerrarMandato;
use App\Models\DesignacaoServico;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class EncerrarMandatoController extends Controller
{
    public function __construct(
        private readonly EncerrarMandato $encerrarMandato,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function form(Request $request, DesignacaoServico $designacao): View
    {
        $this->autorizar($request, $designacao);
        $designacao->load(['pessoa', 'encargo']);

        return view('admin.encerramentos.index', [
            'designacao' => $designacao,
            'destituicaoHabilitada' => (bool) config('identidade.destituicao_habilitada', false),
        ]);
    }

    public function store(Request $request, DesignacaoServico $designacao): RedirectResponse
    {
        $this->autorizar($request, $designacao);
        $dados = $request->validate([
            'estado_final' => ['required', 'in:concluido,entregue,destituido'],
            'motivo' => ['required', 'string', 'max:500'],
            'fundamento_ref' => ['nullable', 'string', 'max:200'],
            'confirmo_ciencia' => ['required', 'in:1,on'],
            'revisao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->encerrarMandato->encerrar(
                $designacao->getKey(),
                $dados['estado_final'],
                $dados['motivo'],
                $dados['fundamento_ref'] ?? null,
                $request->boolean('confirmo_ciencia'),
                (int) $dados['revisao'],
                $this->ator($request),
            );
        } catch (EncerramentoIndisponivelException $e) {
            abort(503, $e->getMessage());
        } catch (ConflitoRevisaoException $e) {
            return back()->withInput()->withErrors(['revisao' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            $texto = mb_strtolower($e->getMessage());
            $chave = match (true) {
                str_contains($texto, 'motivo') => 'motivo',
                str_contains($texto, 'fundamento') => 'fundamento_ref',
                str_contains($texto, 'ciência') => 'confirmo_ciencia',
                default => 'estado_final',
            };

            return back()->withInput()->withErrors([$chave => $e->getMessage()]);
        }

        return redirect()->route('admin.designacoes.show', $designacao)->with('status', 'Mandato encerrado; capacidades do encargo revogadas imediatamente.');
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, DesignacaoServico $designacao): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize('encerrar-mandato', $designacao);
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($request->user(), $designacao);
            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario, DesignacaoServico $designacao): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'mandato.acesso.negado',
                'entidade' => 'designacoes_servico',
                'entidade_id' => (string) $designacao->getKey(),
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
