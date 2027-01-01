<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\TratarSolicitacao;
use App\Funcionalidades\Comunicacao\TriagemIndisponivelException;
use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\SolicitacaoAtendimento;
use App\Models\TratamentoAtendimento;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class TriagemController extends Controller
{
    public function __construct(
        private readonly TratarSolicitacao $tratar,
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar($request, 'atendimento.ver');
        if (! $this->tratar->habilitada()) {
            return view('admin.pedidos', ['habilitada' => false, 'pedidos' => collect(), 'filtros' => [], 'responsaveis' => collect()]);
        }
        $filtros = $request->validate([
            'protocolo' => ['nullable', 'string', 'max:40'],
            'categoria' => ['nullable', 'string', 'max:60'],
            'estado' => ['nullable', 'in:'.implode(',', TratarSolicitacao::ESTADOS)],
            'responsavel_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        return view('admin.pedidos', [
            'habilitada' => true,
            'pedidos' => $this->tratar->listar($filtros),
            'filtros' => $filtros,
            'responsaveis' => $this->responsaveisElegiveis(),
        ]);
    }

    public function show(Request $request, int $solicitacao): View
    {
        return DB::transaction(fn (): View => $this->showSobBloqueio($request, $solicitacao), 3);
    }

    private function showSobBloqueio(Request $request, int $solicitacao): View
    {
        $this->autorizar($request, 'atendimento.ver');
        if (! $this->tratar->habilitada()) {
            return view('admin.pedido', ['habilitada' => false, 'solicitacao' => null]);
        }
        $s = SolicitacaoAtendimento::query()->select([
            'id', 'protocolo', 'categoria', 'estado', 'versao', 'correlacao', 'recebida_em', 'responsavel_id',
            'alvo_tipo', 'alvo_id', 'pendencia', 'projecao_sanitizada', 'projecao_liberada_em', 'conferencia_ref', 'contato_liberado_cifrado',
        ])->lockForUpdate()->find($solicitacao);
        if (! $s instanceof SolicitacaoAtendimento) {
            abort(404);
        }
        $usuario = $this->ator($request);
        $this->autorizar($request, 'atendimento.view', $s);
        $podeConferir = Gate::forUser($usuario)->allows('atendimento.conferir');
        $podeGerir = Gate::forUser($usuario)->allows('atendimento.gerir');
        $podeVerOriginal = Gate::forUser($usuario)->allows('atendimento.ver_original');
        $podeVerContato = Gate::forUser($usuario)->allows('atendimento.ver_contato', $s);

        $projecao = null;
        $projecaoVisivel = false;
        try {
            if ($s->projecao_sanitizada !== null && ($s->projecao_liberada_em !== null || $podeConferir)) {
                if ($podeConferir) {
                    $this->tratar->revalidarConferenteLeitura($usuario);
                } else {
                    $this->tratar->revalidarGestorLeitura($usuario);
                }
                $this->auditarLeitura($s, 'atendimento.projecao_lida', $usuario);
                $projecao = (string) $s->projecao_sanitizada;
                $projecaoVisivel = true;
            }

            $original = null;
            if ($podeVerOriginal) {
                $this->tratar->revalidarConferenteLeitura($usuario);
                $this->auditarLeitura($s, 'atendimento.original_lido', $usuario);
                $bruto = SolicitacaoAtendimento::query()->select(['assunto_cifrado', 'relato_cifrado', 'contato_cifrado'])->findOrFail($s->getKey());
                $original = [
                    'assunto' => $bruto->getAttribute('assunto_cifrado'),
                    'relato' => $bruto->getAttribute('relato_cifrado'),
                    'contato' => $bruto->getAttribute('contato_cifrado'),
                ];
            }

            $contatoLiberado = null;
            if ($podeVerContato) {
                $this->tratar->revalidarGestorLeitura($usuario);
                $this->auditarLeitura($s, 'atendimento.contato_lido', $usuario);
                $bruto = SolicitacaoAtendimento::query()->select(['contato_liberado_cifrado'])->findOrFail($s->getKey());
                $contatoLiberado = $bruto->getAttribute('contato_liberado_cifrado');
            }
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($usuario);
            throw $e;
        }

        $historico = TratamentoAtendimento::query()
            ->with(['autor:id,email,pessoa_id'])
            ->where('solicitacao_id', $s->getKey())
            ->orderBy('versao')
            ->get(['id', 'solicitacao_id', 'versao', 'autor_id', 'instante_utc', 'acao', 'estado', 'decisao', 'motivo', 'conferencia_ref', 'efeito_ref', 'encaminhamento_ref', 'resultado', 'evidencia_ref', 'correlacao']);

        $responsavelAlerta = null;
        if ($s->responsavel_id !== null) {
            $resp = Usuario::query()->with('pessoa')->find($s->responsavel_id);
            if (! $resp instanceof Usuario || ! $resp->ativo || ! $resp->pessoa?->ativo
                || ! ($this->capacidades->temEncargoVigente((int) $resp->pessoa_id, 'CG') || $this->capacidades->temEncargoVigente((int) $resp->pessoa_id, 'SG'))) {
                $responsavelAlerta = 'Responsável atribuído sem autoridade vigente (vacância/inativação) — reatribua para continuar.';
            }
        }

        return view('admin.pedido', [
            'habilitada' => true,
            'solicitacao' => $s,
            'podeConferir' => $podeConferir,
            'podeGerir' => $podeGerir,
            'podeVerOriginal' => $podeVerOriginal,
            'projecao' => $projecao,
            'projecaoVisivel' => $projecaoVisivel,
            'original' => $original,
            'contatoLiberado' => $contatoLiberado,
            'podeResponder' => Gate::forUser($usuario)->allows('atendimento.responder', $s),
            'respostaHabilitada' => (bool) config('triagem.resposta_habilitada', false),
            'historico' => $historico,
            'responsavelAlerta' => $responsavelAlerta,
            'responsaveis' => $podeGerir ? $this->responsaveisElegiveis() : collect(),
        ]);
    }

    public function atribuir(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.gerir');
        $dados = $this->validarDados($request, [
            'responsavel_id' => ['required', 'integer'],
            'motivo' => ['required', 'string', 'max:1000'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);

        return $this->executarComValidacao($solicitacao, fn () => $this->tratar->atribuir($solicitacao, (int) $dados['responsavel_id'], $dados['motivo'], (int) $dados['versao'], $this->ator($request)), 'Pedido atribuído.');
    }

    public function vincular(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.gerir');
        $dados = $this->validarDados($request, [
            'alvo_tipo' => ['required', 'string', 'max:60'],
            'alvo_id' => ['required', 'string', 'max:120'],
            'motivo' => ['required', 'string', 'max:1000'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);

        return $this->executarComValidacao($solicitacao, fn () => $this->tratar->vincular($solicitacao, $dados['alvo_tipo'], $dados['alvo_id'], $dados['motivo'], (int) $dados['versao'], $this->ator($request)), 'Alvo vinculado ao protocolo.');
    }

    public function conferir(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.conferir');
        $validador = Validator::make($request->all(), [
            'conferencia_ref' => ['required', 'string', 'max:200'],
            'projecao_sanitizada' => ['required', 'string', 'max:4000'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);
        if ($validador->fails()) {
            return back()->withErrors($validador)->withInput($request->only(['versao']));
        }
        $dados = $validador->validated();

        return $this->executarComValidacao($solicitacao, fn () => $this->tratar->conferir($solicitacao, $dados['conferencia_ref'], $dados['projecao_sanitizada'], (int) $dados['versao'], $this->ator($request)), 'Conferência registrada; projeção aguarda liberação.', ['projecao_sanitizada']);
    }

    public function liberar(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.liberar');
        $dados = $this->validarDados($request, [
            'liberar_contato' => ['nullable', 'boolean'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);

        return $this->executarComValidacao($solicitacao, fn () => $this->tratar->liberar($solicitacao, (bool) ($dados['liberar_contato'] ?? false), (int) $dados['versao'], $this->ator($request)), 'Projeção sanitizada liberada para CG/SG.');
    }

    public function decidir(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.gerir');
        $dados = $this->validarDados($request, [
            'decisao' => ['required', 'in:procedente,improcedente'],
            'motivo' => ['required', 'string', 'max:1000'],
            'resposta_situacao' => ['required', 'in:pendente,inviavel,registrada'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);

        return $this->executarComValidacao($solicitacao, fn () => $this->tratar->decidir($solicitacao, $dados['decisao'], $dados['motivo'], $dados['resposta_situacao'], (int) $dados['versao'], $this->ator($request)), 'Decisão registrada.');
    }

    public function encaminhar(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.gerir');
        $dados = $this->validarDados($request, [
            'encaminhamento_ref' => ['required', 'string', 'max:200'],
            'motivo' => ['required', 'string', 'max:1000'],
            'encaminhamento_resultado' => ['required', 'in:concluido,pendente'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);

        return $this->executarComValidacao($solicitacao, fn () => $this->tratar->encaminhar($solicitacao, $dados['encaminhamento_ref'], $dados['motivo'], (int) $dados['versao'], $this->ator($request), $dados['encaminhamento_resultado']), 'Encaminhamento registrado.');
    }

    public function executar(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.gerir');
        $dados = $this->validarDados($request, [
            'versao' => ['required', 'integer', 'min:1'],
            'alvo_revisao' => ['required', 'integer', 'min:1'],
            'motivo' => ['nullable', 'string', 'max:1000'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);

        return $this->executarAcao($solicitacao, fn () => $this->tratar->executar($solicitacao, (int) $dados['versao'], $this->ator($request), (int) $dados['alvo_revisao'], (string) ($dados['motivo'] ?? '')), 'Efeito executado pelo serviço do dono e correlacionado ao protocolo.');
    }

    public function responder(Request $request, int $solicitacao): RedirectResponse
    {
        $this->autorizar($request, 'atendimento.gerir');
        $validador = Validator::make($request->all(), [
            'resposta' => ['required', 'string', 'max:4000'],
            'destino_canal' => ['required', 'string', 'max:200'],
            'resultado' => ['required', 'in:preparada,tentativa,entregue,falha,desconhecido'],
            'motivo' => ['nullable', 'string', 'max:1000'],
            'evidencia_ref' => ['nullable', 'string', 'max:200'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);
        if ($validador->fails()) {
            // Sem flash do texto da resposta nem do destino/canal.
            return back()->withErrors($validador)->withInput($request->only(['resultado', 'versao']));
        }
        $dados = $validador->validated();

        return $this->executarAcao($solicitacao, fn () => $this->tratar->responder(
            $solicitacao, $dados['resposta'], $dados['destino_canal'], $dados['resultado'], (int) $dados['versao'], $this->ator($request), $dados['motivo'] ?? null, $dados['evidencia_ref'] ?? null,
        ), 'Resposta manual registrada (sem envio automático).', ['resposta', 'destino_canal']);
    }

    private function executarComValidacao(int $solicitacao, callable $acao, string $sucesso, array $semFlash = []): RedirectResponse
    {
        return $this->executarAcao($solicitacao, $acao, $sucesso, $semFlash);
    }

    /** @param list<string> $semFlash */
    private function executarAcao(int $solicitacao, callable $acao, string $sucesso, array $semFlash = []): RedirectResponse
    {
        try {
            $acao();
        } catch (ConflitoRevisaoException|TriagemIndisponivelException|\InvalidArgumentException $e) {
            // Nunca repopular campos livres (motivo, referências, projeção, resposta, destino): podem conter PII rejeitada.
            $seguros = array_intersect_key(request()->all(), array_flip(['versao', 'decisao', 'resposta_situacao', 'resultado', 'liberar_contato']));

            return back()->withInput($seguros)->withErrors(['atendimento' => $e->getMessage()]);
        }

        return redirect()->route('admin.pedidos.show', $solicitacao)->with('status', $sucesso);
    }

    private function auditarLeitura(SolicitacaoAtendimento $s, string $acao, Usuario $ator): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'atendimento', 'acao' => $acao, 'tipo_acesso' => 'leitura_sensivel',
                'entidade' => 'solicitacoes_atendimento', 'entidade_id' => (string) $s->getKey(),
                'depois' => ['protocolo' => $s->protocolo, 'tipo_acesso' => 'leitura_sensivel'],
            ]);
        } catch (Throwable) {
            abort(503, 'Leitura sensível indisponível (falha de trilha).');
        }
    }

    private function responsaveisElegiveis(): Collection
    {
        return Usuario::query()->with('pessoa:id,nome_exibicao,ativo')->where('ativo', true)->orderBy('id')->get()
            ->filter(fn (Usuario $u) => $u->pessoa?->ativo && ($this->capacidades->temEncargoVigente((int) $u->pessoa_id, 'CG') || $this->capacidades->temEncargoVigente((int) $u->pessoa_id, 'SG')))
            ->values();
    }

    /**
     * Valida sem jamais repopular campos livres (motivo, referências, projeção, resposta, destino), que podem conter PII.
     *
     * @param  array<string, mixed>  $regras
     * @return array<string, mixed>
     */
    private function validarDados(Request $request, array $regras): array
    {
        $validador = Validator::make($request->all(), $regras);
        if ($validador->fails()) {
            $seguros = array_intersect_key($request->all(), array_flip(['versao', 'decisao', 'resposta_situacao', 'resultado', 'liberar_contato']));
            throw new HttpResponseException(back()->withErrors($validador)->withInput($seguros));
        }
        /** @var array<string, mixed> $validados */
        $validados = $validador->validated();

        return $validados;
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, string $habilidade, mixed $argumento = null): void
    {
        try {
            if ($argumento !== null) {
                Gate::forUser($this->ator($request))->authorize($habilidade, $argumento);
            } else {
                Gate::forUser($this->ator($request))->authorize($habilidade);
            }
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
                'correlacao_id' => (string) Str::uuid(), 'origem' => 'web', 'modulo' => 'atendimento',
                'acao' => 'atendimento.acesso.negado', 'entidade' => 'solicitacoes_atendimento',
            ]);
        } catch (Throwable) {
            // negativa não depende da trilha
        }
    }
}
