<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\EnviarMensagem;
use App\Funcionalidades\Comunicacao\MensagemIndisponivelException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\MensagemSaida;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class MensagemSaidaController extends Controller
{
    public function __construct(
        private readonly EnviarMensagem $servico,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'viewAny');

        return response()->view('admin.mensagens', [
            'habilitada' => $this->servico->habilitada(),
            'integrationPronta' => $this->servico->integrationPronta(),
            'grupos' => $this->servico->gruposSanitizados(),
            'mensagens' => $this->servico->listarSanitizado(),
            'idempotencyToken' => (string) Str::uuid(),
            'modeloChave' => 'teste_institucional_v1',
        ])->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function executar(Request $request, string $acao): RedirectResponse
    {
        $acoes = ['grupo' => 'configurarDestino', 'teste' => 'enviar', 'reprocessar' => 'reprocessar'];
        if (! isset($acoes[$acao])) {
            abort(404);
        }
        $this->autorizar($request, $acoes[$acao]);
        try {
            return match ($acao) {
                'grupo' => $this->grupo($request),
                'teste' => $this->teste($request),
                default => $this->reprocessar($request),
            };
        } catch (AuthorizationException $e) {
            $this->negarComTrilha($request, 'revalidacao:'.$acao, $e);
        }
    }

    private function grupo(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'nome' => ['required', 'string', 'max:120'],
            'identificador' => ['required', 'string', 'max:160'],
            'finalidade' => ['required', 'string', 'max:60'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only(['nome', 'finalidade']));
        }
        $dados = $validator->validated();
        try {
            $grupo = $this->servico->autorizarGrupo(
                (string) $dados['nome'],
                (string) $dados['identificador'],
                (string) $dados['finalidade'],
                $this->ator($request),
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['identificador' => $e->getMessage()])->withInput($request->only(['nome', 'finalidade']));
        }

        return redirect()->route('admin.mensagens.index')
            ->with('status', 'Grupo autorizado #'.$grupo->getKey().' ('.$grupo->nome.'); identificador não é exibido nem gravado em claro na trilha.');
    }

    private function teste(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'grupo_id' => ['required', 'integer', 'min:1'],
            'chave_idempotencia' => ['nullable', 'string', 'max:120'],
            'texto' => ['prohibited'],
            'mensagem' => ['prohibited'],
            'conteudo' => ['prohibited'],
            'destinatario' => ['prohibited'],
            'numero' => ['prohibited'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only(['grupo_id', 'chave_idempotencia']));
        }
        $dados = $validator->validated();
        try {
            $mensagem = $this->servico->enviarTesteInstitucional(
                (int) $dados['grupo_id'],
                $this->ator($request),
                isset($dados['chave_idempotencia']) && $dados['chave_idempotencia'] !== '' ? (string) $dados['chave_idempotencia'] : null,
            );
        } catch (MensagemIndisponivelException $e) {
            abort(503, $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['grupo_id' => $e->getMessage()])->withInput($request->only(['grupo_id', 'chave_idempotencia']));
        }

        return redirect()->route('admin.mensagens.index')->with(
            'status',
            'Mensagem de teste institucional registrada como intenção #'.$mensagem->getKey().' (modelo fixo '.$mensagem->modelo_chave.' v'.$mensagem->modelo_versao.'). Nenhum texto livre foi aceito; o worker processará após commit.'
        );
    }

    private function reprocessar(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'mensagem_id' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }
        $dados = $validator->validated();
        try {
            $mensagem = $this->servico->reprocessar((int) $dados['mensagem_id'], $this->ator($request));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['mensagem_id' => $e->getMessage()]);
        }

        return redirect()->route('admin.mensagens.index')->with('status', 'Mensagem #'.$mensagem->getKey().' reenfileirada para nova tentativa usando a mesma chave de idempotência.');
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
            Gate::forUser($this->ator($request))->authorize($acao, MensagemSaida::class);
        } catch (AuthorizationException $e) {
            $this->negarComTrilha($request, $acao, $e);
        }
    }

    private function negarComTrilha(Request $request, string $acao, AuthorizationException $e): never
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $request->user() instanceof Usuario ? $request->user()->getKey() : null,
                'ator_tipo' => $request->user() instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'mensagem.acesso.negado',
                'justificativa' => 'Ação: '.$acao,
                'entidade' => 'mensagens_saida',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a negativa de acesso.');
        }
        throw $e;
    }
}
