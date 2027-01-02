<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\ContextoElevacao;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\Vigencia;
use App\Models\Configuracao;
use App\Models\DesignacaoServico;
use App\Models\Pessoa;
use App\Models\ReferenciaPublica;
use App\Models\SolicitacaoAtendimento;
use App\Models\TratamentoAtendimento;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Triagem humana de pedidos (Story 2.6): caixa/detalhe sanitizados, atribuição, conferência
 * segregada (E2-K), projeção liberada, alvo opcional com allowlist/Policy, decisão fundamentada,
 * encaminhamento, efeito real pelo dono e resposta manual registrada — nunca original na projeção
 * CG/SG, nunca envio automático, versão otimista sob lock, trilha atômica e fail-closed.
 */
class TratarSolicitacao
{
    public const ESTADOS = ['recebida', 'em_analise', 'atendida', 'indeferida'];

    /** Padrões de contato/endereço/documento que nunca devem ser copiados para motivo/referências/histórico/trilha. */
    private const PADROES_PII = [
        '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
        '/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/',
        '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/',
        '/\b(?:\+?55\s*)?\(?\d{2}\)?\s*9?\d{4}[-\s]?\d{4}\b/',
        '/\b(?:r\.|rua|avenida|av\.?|travess?a|estrada|rodovia|alameda|pra[cç]a|bairro|cep|kit)\s*[,\-]?\s*[A-Za-zÀ-ÿ0-9]/iu',
    ];

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
        private readonly ManterConfiguracao $configuracao,
    ) {}

    public function habilitada(): bool
    {
        return (bool) config('triagem.habilitada', false);
    }

    /**
     * @param  array{protocolo?: ?string, categoria?: ?string, estado?: ?string, responsavel_id?: ?int, q?: ?string}  $filtros
     * @return Collection<int, SolicitacaoAtendimento>
     */
    public function listar(array $filtros = []): Collection
    {
        $consulta = SolicitacaoAtendimento::query()
            ->select(['id', 'protocolo', 'categoria', 'estado', 'versao', 'recebida_em', 'responsavel_id', 'alvo_tipo', 'alvo_id', 'pendencia', 'projecao_sanitizada', 'projecao_liberada_em', 'conferencia_ref'])
            ->with(['responsavel:id,pessoa_id,email'])
            ->orderByDesc('id');
        if (! empty($filtros['protocolo'])) {
            $consulta->where('protocolo', 'like', '%'.addcslashes((string) $filtros['protocolo'], '%_').'%');
        }
        if (! empty($filtros['categoria'])) {
            $consulta->where('categoria', (string) $filtros['categoria']);
        }
        if (! empty($filtros['estado'])) {
            $consulta->where('estado', (string) $filtros['estado']);
        }
        if (! empty($filtros['responsavel_id'])) {
            $consulta->where('responsavel_id', (int) $filtros['responsavel_id']);
        }
        if (! empty($filtros['q'])) {
            $termo = '%'.addcslashes((string) $filtros['q'], '%_').'%';
            // Busca somente em metadados e na projeção já liberada; nunca no conteúdo cifrado original.
            $consulta->where(function ($w) use ($termo): void {
                $w->where('protocolo', 'like', $termo)
                    ->orWhere(fn ($p) => $p->whereNotNull('projecao_liberada_em')->where('projecao_sanitizada', 'like', $termo));
            });
        }

        return $consulta->get();
    }

    public function atribuir(int $solicitacaoId, int $responsavelId, string $motivo, int $versaoEsperada, Usuario $ator): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();
        $motivo = $this->validarMotivo($motivo);

        return DB::transaction(function () use ($solicitacaoId, $responsavelId, $motivo, $versaoEsperada, $ator): SolicitacaoAtendimento {
            $ator = $this->exigirGestorVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            $alvo = Usuario::query()->with('pessoa')->find($responsavelId);
            if (! $alvo instanceof Usuario || ! $alvo->ativo || ! $alvo->pessoa?->ativo
                || ! $this->capacidades->temEncargoVigente((int) $alvo->pessoa_id, 'CG')
                && ! $this->capacidades->temEncargoVigente((int) $alvo->pessoa_id, 'SG')) {
                throw new \InvalidArgumentException('Responsável deve ser pessoa ativa com encargo CG/SG vigente.');
            }
            $s->responsavel_id = $responsavelId;
            if ($s->estado === 'recebida') {
                $s->estado = 'em_analise';
            }
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $this->registrarTratamento($s, $ator, 'atribuir', $motivo, ['responsavel_id' => $responsavelId]);

            return $s->refresh();
        });
    }

    public function vincular(int $solicitacaoId, string $alvoTipo, string $alvoId, string $motivo, int $versaoEsperada, Usuario $ator): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();
        $motivo = $this->validarMotivo($motivo);
        $alvoTipo = trim($alvoTipo);
        $alvoId = trim($alvoId);
        if ($alvoTipo === '' || $alvoId === '' || mb_strlen($alvoTipo) > 60 || mb_strlen($alvoId) > 120) {
            throw new \InvalidArgumentException('Informe o par tipo/ID do alvo.');
        }
        $this->validarSemPii($alvoId, 'ID do alvo');
        $permitidos = (array) config('triagem.alvos_permitidos', []);
        if (! in_array($alvoTipo, $permitidos, true)) {
            throw new \InvalidArgumentException('Alvo indisponível ou não autorizado.');
        }

        return DB::transaction(function () use ($solicitacaoId, $alvoTipo, $alvoId, $motivo, $versaoEsperada, $ator): SolicitacaoAtendimento {
            $ator = $this->exigirGestorVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            if ($alvoTipo !== 'referencia_publica') {
                throw new \InvalidArgumentException('Tipo de alvo sem adaptador homologado.');
            }
            $id = ctype_digit($alvoId) ? (int) $alvoId : 0;
            $referencia = $id > 0 ? ReferenciaPublica::query()->find($id) : null;
            if (! $referencia instanceof ReferenciaPublica || ! Gate::forUser($ator)->allows('revogarReferencia', Configuracao::class)) {
                // Mesma negativa genérica para inexistente e desautorizado (não revela existência).
                throw new \InvalidArgumentException('Alvo indisponível ou não autorizado.');
            }
            $s->alvo_tipo = $alvoTipo;
            $s->alvo_id = $alvoId;
            if ($s->estado === 'recebida') {
                $s->estado = 'em_analise';
            }
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $this->registrarTratamento($s, $ator, 'vincular', $motivo, ['alvo_tipo' => $alvoTipo, 'alvo_id' => $alvoId]);

            return $s->refresh();
        });
    }

    public function conferir(int $solicitacaoId, string $conferenciaRef, string $projecao, int $versaoEsperada, Usuario $ator): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();
        $conferenciaRef = trim($conferenciaRef);
        $projecao = trim($projecao);
        if ($conferenciaRef === '' || mb_strlen($conferenciaRef) > 200) {
            throw new \InvalidArgumentException('Informe a referência da conferência humana.');
        }
        if ($projecao === '' || mb_strlen($projecao) > 4000 || preg_match('/[<>]/', $projecao) === 1) {
            throw new \InvalidArgumentException('Projeção sanitizada deve ser texto puro (até 4000 caracteres, sem HTML).');
        }
        $this->validarSemPii($conferenciaRef, 'referência da conferência');
        $this->validarSemPii($projecao, 'projeção sanitizada');

        return DB::transaction(function () use ($solicitacaoId, $conferenciaRef, $projecao, $versaoEsperada, $ator): SolicitacaoAtendimento {
            $ator = $this->exigirConferenteVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            $s->conferencia_ref = $conferenciaRef;
            $s->projecao_sanitizada = $projecao;
            // Projeção só se torna visível a CG/SG após a liberação (ação separada).
            $s->projecao_liberada_em = null;
            if ($s->estado === 'recebida') {
                $s->estado = 'em_analise';
            }
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $this->registrarTratamento($s, $ator, 'conferir', null, ['conferencia_ref' => $conferenciaRef, 'projecao_sanitizada' => $projecao], $conferenciaRef);

            return $s->refresh();
        });
    }

    public function liberar(int $solicitacaoId, bool $liberarContato, int $versaoEsperada, Usuario $ator): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();

        return DB::transaction(function () use ($solicitacaoId, $liberarContato, $versaoEsperada, $ator): SolicitacaoAtendimento {
            $ator = $this->exigirConferenteVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            if ($s->conferencia_ref === null || $s->projecao_sanitizada === null) {
                throw new \InvalidArgumentException('Conferência humana pendente: registre a projeção sanitizada antes de liberar.');
            }
            $s->projecao_liberada_em = CarbonImmutable::now()->utc();
            if ($liberarContato) {
                $contatoOriginal = $s->getAttribute('contato_cifrado');
                if ($contatoOriginal === null || $contatoOriginal === '') {
                    throw new \InvalidArgumentException('Pedido sem contato de retorno.');
                }
                $s->setAttribute('contato_liberado_cifrado', (string) $contatoOriginal);
            }
            if ($s->estado === 'recebida') {
                $s->estado = 'em_analise';
            }
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $this->registrarTratamento($s, $ator, 'liberar', $liberarContato ? 'contato próprio liberado ao operador do pedido' : null, ['liberou_contato' => $liberarContato], null);
            if ($liberarContato) {
                $this->auditoria->registrar([
                    'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'web', 'modulo' => 'atendimento', 'acao' => 'atendimento.contato_liberado',
                    'entidade' => 'solicitacoes_atendimento', 'entidade_id' => (string) $s->getKey(),
                    'depois' => ['contato_liberado' => true, 'protocolo' => $s->protocolo],
                ]);
            }

            return $s->refresh();
        });
    }

    public function encaminhar(int $solicitacaoId, string $encaminhamentoRef, string $motivo, int $versaoEsperada, Usuario $ator, string $resultado = 'concluido'): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();
        $ref = trim($encaminhamentoRef);
        $motivo = $this->validarMotivo($motivo);
        if ($ref === '' || mb_strlen($ref) > 200) {
            throw new \InvalidArgumentException('Informe a referência do encaminhamento.');
        }
        $this->validarSemPii($ref, 'referência do encaminhamento');
        if (! in_array($resultado, ['concluido', 'pendente'], true)) {
            throw new \InvalidArgumentException('Resultado do encaminhamento inválido.');
        }

        return DB::transaction(function () use ($solicitacaoId, $ref, $motivo, $versaoEsperada, $ator, $resultado): SolicitacaoAtendimento {
            $ator = $this->exigirGestorVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            if ($s->projecao_liberada_em === null) {
                throw new \InvalidArgumentException('Projeção precisa estar liberada antes do encaminhamento.');
            }
            if ($s->estado === 'recebida') {
                $s->estado = 'em_analise';
            }
            // Registro de intenção pendente não conta como conclusão do encaminhamento.
            $concluido = $resultado === 'concluido';
            $s->pendencia = $concluido ? null : 'Encaminhamento pendente de confirmação';
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $extras = $concluido ? ['encaminhamento_ref' => $ref] : ['encaminhamento_ref' => null, 'encaminhamento_pendente_ref' => $ref];
            $this->registrarTratamento($s, $ator, 'encaminhar', $motivo, $extras, $concluido ? $ref : null);

            return $s->refresh();
        });
    }

    public function decidir(int $solicitacaoId, string $decisao, string $motivo, string $respostaSituacao, int $versaoEsperada, Usuario $ator): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();
        $motivo = $this->validarMotivo($motivo);
        if (! in_array($decisao, ['procedente', 'improcedente'], true)) {
            throw new \InvalidArgumentException('Decisão inválida.');
        }
        if (! in_array($respostaSituacao, ['pendente', 'inviavel', 'registrada'], true)) {
            throw new \InvalidArgumentException('Situação de resposta inválida.');
        }

        return DB::transaction(function () use ($solicitacaoId, $decisao, $motivo, $respostaSituacao, $versaoEsperada, $ator): SolicitacaoAtendimento {
            $ator = $this->exigirGestorVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            $temContato = $s->getRawOriginal('contato_cifrado') !== null && $s->getRawOriginal('contato_cifrado') !== '';
            if ($respostaSituacao === 'inviavel' && $temContato) {
                throw new \InvalidArgumentException('Retorno inviável só se aplica a pedido sem contato; com contato registre a resposta ou mantenha pendência.');
            }
            $ultimoResultado = TratamentoAtendimento::query()->where('solicitacao_id', $s->getKey())->where('acao', 'responder')->orderByDesc('versao')->value('resultado');
            if ($respostaSituacao === 'registrada' && $ultimoResultado !== 'entregue') {
                throw new \InvalidArgumentException('O retorno registrado deve ter resultado comprovado.');
            }
            $efeitoConcluido = TratamentoAtendimento::query()->where('solicitacao_id', $s->getKey())->where('acao', 'executar')->whereNotNull('efeito_ref')->exists();
            // Vale o encaminhamento mais recente: pendente posterior não pode ser encoberto por conclusão antiga nem por efeito antigo.
            $ultimoEncaminhamento = TratamentoAtendimento::query()->where('solicitacao_id', $s->getKey())->where('acao', 'encaminhar')->orderByDesc('versao')->first(['encaminhamento_ref']);
            $encaminhamentoPendente = $ultimoEncaminhamento !== null && $ultimoEncaminhamento->encaminhamento_ref === null;
            $encaminhamentoConcluido = $ultimoEncaminhamento !== null && $ultimoEncaminhamento->encaminhamento_ref !== null;
            $pendencia = null;
            $estado = 'em_analise';
            if ($decisao === 'procedente' && $encaminhamentoPendente) {
                $pendencia = 'Encaminhamento pendente de confirmação';
            } elseif ($decisao === 'procedente' && ! ($efeitoConcluido || $encaminhamentoConcluido)) {
                $pendencia = 'Efeito/encaminhamento pendente';
            } elseif ($respostaSituacao === 'pendente') {
                if ($temContato) {
                    $pendencia = 'Resposta pendente';
                } else {
                    throw new \InvalidArgumentException('Informe situação de resposta explícita: sem contato, registre retorno inviável.');
                }
            } else {
                $estado = $decisao === 'procedente' ? 'atendida' : 'indeferida';
            }
            $s->estado = $estado;
            $s->pendencia = $pendencia;
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $this->registrarTratamento($s, $ator, 'decidir', $motivo, ['decisao' => $decisao, 'resposta_situacao' => $respostaSituacao, 'estado' => $estado, 'pendencia' => $pendencia], null, $decisao);

            return $s->refresh();
        });
    }

    public function executar(int $solicitacaoId, int $versaoEsperada, Usuario $ator, int $alvoRevisaoEsperada, string $motivo = ''): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();

        return DB::transaction(function () use ($solicitacaoId, $versaoEsperada, $ator, $alvoRevisaoEsperada, $motivo): SolicitacaoAtendimento {
            $ator = $this->exigirGestorVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            $decisao = TratamentoAtendimento::query()->where('solicitacao_id', $s->getKey())->where('acao', 'decidir')->orderByDesc('versao')->value('decisao');
            if ($decisao !== 'procedente') {
                throw new \InvalidArgumentException('O efeito exige decisão procedente vigente.');
            }
            if ($s->alvo_tipo === null || $s->alvo_id === null) {
                throw new \InvalidArgumentException('Pedido sem alvo vinculado.');
            }
            if ($s->alvo_tipo !== 'referencia_publica') {
                throw new \InvalidArgumentException('Sem adaptador homologado para este alvo.');
            }
            if (TratamentoAtendimento::query()->where('solicitacao_id', $s->getKey())->where('acao', 'executar')->whereNotNull('efeito_ref')->exists()) {
                throw new \InvalidArgumentException('Efeito já registrado para este pedido; não repetir.');
            }
            $id = (int) $s->alvo_id;
            // Efeito real pelo serviço do dono (revalida a autoridade da fonte; não substitui pela permissão do atendimento).
            $referencia = $this->configuracao->revogarReferencia($id, $ator, $alvoRevisaoEsperada);
            $efeitoRef = 'referencia_publica:'.$id.':revisao'.(int) $referencia->revisao;
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $this->registrarTratamento($s, $ator, 'executar', $motivo !== '' ? $this->validarMotivo($motivo) : 'Efeito aplicado pelo dono', ['efeito_ref' => $efeitoRef], $efeitoRef);

            return $s->refresh();
        });
    }

    public function responder(int $solicitacaoId, string $resposta, string $destinoCanal, string $resultado, int $versaoEsperada, Usuario $ator, ?string $motivo = null, ?string $evidenciaRef = null): SolicitacaoAtendimento
    {
        $this->exigirHabilitada();
        if (! (bool) config('triagem.resposta_habilitada', false)) {
            throw new TriagemIndisponivelException('Resposta manual pendente de homologação de canal/procedimento.');
        }
        $resposta = trim($resposta);
        $destinoCanal = trim($destinoCanal);
        if ($resposta === '' || mb_strlen($resposta) > 4000 || $destinoCanal === '' || mb_strlen($destinoCanal) > 200) {
            throw new \InvalidArgumentException('Resposta e destino/canal são obrigatórios dentro dos limites.');
        }
        if (! in_array($resultado, ['preparada', 'tentativa', 'entregue', 'falha', 'desconhecido'], true)) {
            throw new \InvalidArgumentException('Resultado da resposta inválido.');
        }
        $motivo = $motivo !== null && trim($motivo) !== '' ? $this->validarMotivo($motivo) : null;
        $evidenciaRef = $evidenciaRef !== null && trim($evidenciaRef) !== '' ? trim($evidenciaRef) : null;
        if ($evidenciaRef !== null) {
            if (mb_strlen($evidenciaRef) > 200) {
                throw new \InvalidArgumentException('Evidência deve ter até 200 caracteres.');
            }
            $this->validarSemPii($evidenciaRef, 'evidência');
        }
        if ($resultado === 'entregue' && $evidenciaRef === null) {
            throw new \InvalidArgumentException('Informe a referência de evidência comprovável para resultado entregue.');
        }

        return DB::transaction(function () use ($solicitacaoId, $resposta, $destinoCanal, $resultado, $versaoEsperada, $ator, $motivo, $evidenciaRef): SolicitacaoAtendimento {
            $ator = $this->exigirGestorVigente($ator);
            $s = $this->bloquearSolicitacao($solicitacaoId);
            $this->conferirVersao($s, $versaoEsperada);
            if ((int) $s->responsavel_id !== (int) $ator->getKey()) {
                throw new AuthorizationException('Somente o operador responsável atribuído pode registrar resposta.');
            }
            if ($s->getRawOriginal('contato_liberado_cifrado') === null) {
                throw new \InvalidArgumentException('Contato de retorno não foi liberado ao operador do pedido.');
            }
            $ultimoResultado = TratamentoAtendimento::query()->where('solicitacao_id', $s->getKey())->where('acao', 'responder')->orderByDesc('versao')->value('resultado');
            if ($ultimoResultado === 'desconhecido' && (! in_array($resultado, ['entregue', 'falha'], true) || $motivo === null || $evidenciaRef === null)) {
                throw new \InvalidArgumentException('Reconcilie o resultado desconhecido com resultado comprovado (entregue/falha), motivo e evidência.');
            }
            $pendencia = match ($resultado) {
                'preparada' => 'Resposta preparada — retorno manual pendente',
                'tentativa' => 'Resposta aguardando confirmação',
                'desconhecido' => 'Resultado da resposta desconhecido — reconciliar',
                'falha' => 'Falha no retorno — nova tentativa necessária',
                default => null,
            };
            $s->pendencia = $pendencia;
            $s->versao = (int) $s->versao + 1;
            $s->save();
            $this->registrarTratamento($s, $ator, 'responder', $motivo, [
                'resultado' => $resultado, 'tem_resposta' => true, 'tem_destino' => true, 'tem_evidencia' => $evidenciaRef !== null, 'pendencia' => $pendencia,
            ], null, null, $resposta, $destinoCanal, $resultado, $evidenciaRef);

            return $s->refresh();
        });
    }

    public function conferente(Usuario $usuario): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        if (app()->bound(ContextoElevacao::class) && app(ContextoElevacao::class)->ativaParaPessoa((int) $usuario->pessoa_id)) {
            return true;
        }
        if (in_array((string) $usuario->getAttribute('email'), (array) config('triagem.conferentes', []), true)) {
            return true;
        }

        return $this->capacidades->temEncargoVigente((int) $usuario->pessoa_id, 'CKI');
    }

    /** Revalida o conferente sob bloqueio antes de entregar leitura original/projeção (AC-04). */
    public function revalidarConferenteLeitura(Usuario $ator): void
    {
        DB::transaction(function () use ($ator): void {
            $this->conferenteVigenteSobLock($ator);
        });
    }

    /** Revalida gestor CG/SG sob bloqueio antes de entregar leitura sensível de projeção/contato (AC-06). */
    public function revalidarGestorLeitura(Usuario $ator): void
    {
        DB::transaction(function () use ($ator): void {
            $this->exigirGestorVigente($ator);
        });
    }

    /** @param array<string, mixed> $extras */
    private function registrarTratamento(SolicitacaoAtendimento $s, Usuario $ator, string $acao, ?string $motivo, array $extras, ?string $conferenciaRef = null, ?string $decisao = null, ?string $resposta = null, ?string $destino = null, ?string $resultado = null, ?string $evidenciaRef = null): TratamentoAtendimento
    {
        $correlacao = (string) Str::uuid();
        $tratamento = new TratamentoAtendimento;
        $tratamento->solicitacao_id = $s->getKey();
        $tratamento->versao = (int) $s->versao;
        $tratamento->autor_id = $ator->getKey();
        $tratamento->instante_utc = CarbonImmutable::now()->utc();
        $tratamento->acao = $acao;
        $tratamento->estado = (string) $s->estado;
        $tratamento->decisao = $decisao ?? ($extras['decisao'] ?? null);
        $tratamento->motivo = $motivo !== null ? mb_substr($motivo, 0, 1000) : null;
        $tratamento->conferencia_ref = $conferenciaRef ?? ($extras['conferencia_ref'] ?? null);
        $tratamento->projecao_sanitizada = $extras['projecao_sanitizada'] ?? null;
        $tratamento->efeito_ref = $extras['efeito_ref'] ?? null;
        $tratamento->encaminhamento_ref = $extras['encaminhamento_ref'] ?? null;
        $tratamento->resultado = $resultado ?? ($extras['resultado'] ?? null);
        $tratamento->evidencia_ref = $evidenciaRef;
        $tratamento->correlacao = $correlacao;
        if ($resposta !== null) {
            $tratamento->resposta_cifrada = $resposta;
        }
        if ($destino !== null) {
            $tratamento->destino_canal_cifrado = $destino;
        }
        $tratamento->save();

        $this->auditoria->registrar([
            'usuario_id' => $ator->getKey(),
            'ator_tipo' => 'usuario',
            'correlacao_id' => $correlacao,
            'origem' => 'web',
            'modulo' => 'atendimento',
            'acao' => 'atendimento.'.$acao,
            'justificativa' => $motivo !== null ? mb_substr($motivo, 0, 500) : null,
            'entidade' => 'solicitacoes_atendimento',
            'entidade_id' => (string) $s->getKey(),
            'depois' => array_merge([
                'protocolo' => $s->protocolo, 'acao' => $acao, 'estado' => $s->estado, 'versao' => (int) $s->versao,
                'decisao' => $tratamento->decisao, 'resultado' => $tratamento->resultado,
                'tem_projecao' => $s->projecao_sanitizada !== null, 'projecao_liberada' => $s->projecao_liberada_em !== null,
            ], array_diff_key($extras, ['projecao_sanitizada' => true])),
        ]);

        return $tratamento;
    }

    private function exigirHabilitada(): void
    {
        if (! $this->habilitada()) {
            throw new TriagemIndisponivelException;
        }
    }

    private function exigirGestorVigente(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_atendimento');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    private function exigirConferenteVigente(Usuario $ator): Usuario
    {
        return $this->conferenteVigenteSobLock($ator);
    }

    private function conferenteVigenteSobLock(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        if (! $atual instanceof Usuario || ! $pessoa instanceof Pessoa || ! $atual->ativo || ! $pessoa->ativo) {
            throw new AuthorizationException('Conta ou pessoa inativa.');
        }
        $elevacao = app()->bound(ContextoElevacao::class) && app(ContextoElevacao::class)->ativaParaPessoa((int) $pessoa->getKey());
        $naLista = in_array((string) $atual->getAttribute('email'), (array) config('triagem.conferentes', []), true);
        $ckiVigente = false;
        if (! $elevacao && ! $naLista) {
            $agora = CarbonImmutable::now()->utc();
            $designacoes = DesignacaoServico::query()
                ->where('pessoa_id', $pessoa->getKey())
                ->where('status', 'ativo')
                ->whereHas('encargo', fn ($q) => $q->where('codigo', 'CKI')->where('ativo', true))
                ->lockForUpdate()
                ->get();
            foreach ($designacoes as $d) {
                $inicio = $d->getAttribute('inicio');
                $termino = $d->getAttribute('termino');
                if ($inicio instanceof \DateTimeInterface && $termino instanceof \DateTimeInterface
                    && Vigencia::vigenteNoInstante(CarbonImmutable::instance($inicio), CarbonImmutable::instance($termino), $agora)) {
                    $ckiVigente = true;
                    break;
                }
            }
        }
        if (! ($elevacao || $naLista || $ckiVigente)) {
            throw new AuthorizationException('Conferência humana restrita ao conferente legitimado (E2-K) ou Coordenador do Kit vigente.');
        }

        return $atual;
    }

    private function bloquearSolicitacao(int $id): SolicitacaoAtendimento
    {
        $s = SolicitacaoAtendimento::query()->lockForUpdate()->find($id);
        if (! $s instanceof SolicitacaoAtendimento) {
            throw new \InvalidArgumentException('Pedido inexistente.');
        }

        return $s;
    }

    private function conferirVersao(SolicitacaoAtendimento $s, int $esperada): void
    {
        if ((int) $s->versao !== $esperada) {
            throw new ConflitoRevisaoException('O pedido foi alterado por outra sessão. Recarregue antes de continuar.');
        }
    }

    private function validarMotivo(string $motivo): string
    {
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 1000) {
            throw new \InvalidArgumentException('Informe o motivo (até 1000 caracteres).');
        }
        $this->validarSemPii($motivo, 'motivo');

        return $motivo;
    }

    private function validarSemPii(string $texto, string $campo): void
    {
        foreach (self::PADROES_PII as $padrao) {
            if (preg_match($padrao, $texto) === 1) {
                throw new \InvalidArgumentException('Não copie contato, endereço ou dado pessoal para '.$campo.'; descreva sem conteúdo do pedido.');
            }
        }
    }
}
