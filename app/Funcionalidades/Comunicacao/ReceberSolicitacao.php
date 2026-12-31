<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Configuracao;
use App\Models\EventoOutbox;
use App\Models\Pessoa;
use App\Models\SolicitacaoAtendimento;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Recepção pública de solicitações gerais (Story 2.5): formulário SSR com protocolo,
 * conteúdo original cifrado, trilha redigida e envelope/outbox com duas intenções duráveis
 * (CG e SG) na mesma transação. Sem transporte, sem leitura pública por protocolo e sem PII
 * em projeções/listas/trilha; habilitada apenas com gates homologados e controle auditado.
 */
class ReceberSolicitacao
{
    public const TIPO_EVENTO = 'recepcao_solicitacao_recebida';

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /** @return array{habilitada: bool, versao: int, habilitavel: bool} */
    public function estadoHabilitacao(): array
    {
        $registro = Configuracao::query()->where('chave', 'recepcao_habilitada')->orderByDesc('versao')->first();
        $versao = $registro instanceof Configuracao ? (int) $registro->versao : 0;
        $ligada = $registro instanceof Configuracao && (($registro->getAttribute('valor_publicavel')['texto'] ?? '0') === '1');
        $habilitavel = (bool) config('recepcao.habilitavel', false);

        return ['habilitada' => $habilitavel && $ligada, 'versao' => $versao, 'habilitavel' => $habilitavel];
    }

    public function habilitada(): bool
    {
        return $this->estadoHabilitacao()['habilitada'];
    }

    public function definirHabilitacao(bool $habilitada, int $versaoEsperada, string $motivo, Usuario $ator): int
    {
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Informe o motivo da mudança de habilitação (até 500 caracteres).');
        }

        return DB::transaction(function () use ($habilitada, $versaoEsperada, $motivo, $ator): int {
            $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
            $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
            $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
                && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
                && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_recepcao');
            if (! $vigente) {
                throw new AuthorizationException('Autoridade revogada no momento da operação.');
            }
            if ($habilitada && ! config('recepcao.habilitavel', false)) {
                throw new \InvalidArgumentException('Habilitação pendente de homologação (E2-K, finalidade, chaves e antiabuso). Mantida desabilitada.');
            }
            $ultimo = Configuracao::query()->where('chave', 'recepcao_habilitada')->orderByDesc('versao')->lockForUpdate()->first();
            $versaoAtual = $ultimo instanceof Configuracao ? (int) $ultimo->versao : 0;
            if ($versaoAtual !== $versaoEsperada) {
                throw new ConflitoRevisaoException('A habilitação foi alterada por outra sessão. Recarregue antes de salvar.');
            }
            $antesLigada = $ultimo instanceof Configuracao && (($ultimo->getAttribute('valor_publicavel')['texto'] ?? '0') === '1');
            $registro = new Configuracao;
            $registro->chave = 'recepcao_habilitada';
            $registro->versao = $versaoAtual + 1;
            $registro->setAttribute('valor_publicavel', ['texto' => $habilitada ? '1' : '0']);
            $registro->autor_id = $atual->getKey();
            $registro->criado_em = CarbonImmutable::now()->utc();
            $registro->save();

            $this->auditoria->registrar([
                'usuario_id' => $atual->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'recepcao',
                'acao' => 'recepcao.habilitacao_alterada',
                'justificativa' => $motivo,
                'entidade' => 'configuracoes',
                'entidade_id' => (string) $registro->getKey(),
                'antes' => ['habilitada' => $antesLigada, 'versao' => $versaoAtual],
                'depois' => ['habilitada' => $habilitada, 'versao' => (int) $registro->versao],
            ]);

            return (int) $registro->versao;
        });
    }

    /**
     * Recebe a submissão pública de forma idempotente e atômica.
     *
     * @param  array{categoria: string, assunto?: ?string, relato: string, contato?: ?string}  $dados
     * @return array{protocolo: string, reutilizada: bool}
     */
    public function receber(array $dados, string $contextoToken, string $chaveSubmissao, ?string $ip = null, ?string $userAgent = null): array
    {
        if (! $this->habilitada()) {
            throw new RecepcaoIndisponivelException('Recepção de solicitações desabilitada (pendente de homologação).');
        }
        $contextoToken = trim($contextoToken);
        $chaveSubmissao = trim($chaveSubmissao);
        if (preg_match('/^[A-Za-z0-9_\-]{16,64}$/', $contextoToken) !== 1 || preg_match('/^[A-Za-z0-9_\-]{16,64}$/', $chaveSubmissao) !== 1) {
            throw new \InvalidArgumentException('Contexto ou chave de submissão inválidos.');
        }
        $categoria = (string) $dados['categoria'];
        if (! in_array($categoria, (array) config('recepcao.categorias', []), true)) {
            throw new \InvalidArgumentException('Categoria inválida.');
        }
        $limites = (array) config('recepcao.limites', ['assunto' => 120, 'relato' => 4000, 'contato' => 200]);
        $assunto = trim((string) ($dados['assunto'] ?? ''));
        if ($assunto === '') {
            $assunto = null;
        }
        $relato = trim((string) $dados['relato']);
        $contato = trim((string) ($dados['contato'] ?? ''));
        if ($contato === '') {
            $contato = null;
        }
        if ($relato === '' || mb_strlen($relato) > (int) ($limites['relato'] ?? 4000)) {
            throw new \InvalidArgumentException('Relato obrigatório dentro do limite homologado.');
        }
        if ($assunto !== null && mb_strlen($assunto) > (int) ($limites['assunto'] ?? 120)) {
            throw new \InvalidArgumentException('Assunto acima do limite homologado.');
        }
        if ($contato !== null) {
            if (mb_strlen($contato) > (int) ($limites['contato'] ?? 200) || ! $this->contatoValido($contato)) {
                throw new \InvalidArgumentException('Contato de retorno inválido.');
            }
        }

        $chave = (string) config('app.key');
        $contextoHash = hash_hmac('sha256', 'recepcao:contexto:'.$contextoToken, $chave);
        $submissaoHash = hash_hmac('sha256', 'recepcao:submissao:'.$chaveSubmissao, $chave);
        $identidade = hash_hmac('sha256', 'recepcao:identidade:'.json_encode([$categoria, $assunto, $relato, $contato], JSON_UNESCAPED_UNICODE), $chave);
        $correlacao = (string) Str::uuid();

        try {
            $resultado = DB::transaction(function () use ($contextoHash, $submissaoHash, $identidade, $categoria, $assunto, $relato, $contato, $correlacao, $chave): array {
                $existente = SolicitacaoAtendimento::query()
                    ->where('contexto_protegido', $contextoHash)
                    ->where('submissao_protegida', $submissaoHash)
                    ->lockForUpdate()
                    ->first();
                if ($existente instanceof SolicitacaoAtendimento) {
                    if (! hash_equals((string) $existente->identidade_operacao_protegida, $identidade)) {
                        throw new ConflitoRevisaoException('Já existe uma submissão confirmada com esta chave e conteúdo diferente.');
                    }

                    return ['protocolo' => (string) $existente->protocolo, 'reutilizada' => true, 'id' => (int) $existente->getKey()];
                }

                $protocolo = $this->gerarProtocoloUnico();
                $solicitacao = new SolicitacaoAtendimento;
                $solicitacao->protocolo = $protocolo;
                $solicitacao->categoria = $categoria;
                $solicitacao->assunto_cifrado = $assunto;
                $solicitacao->relato_cifrado = $relato;
                $solicitacao->contato_cifrado = $contato;
                $solicitacao->chave_ref = (string) config('recepcao.chave_ref', 'app.key');
                $solicitacao->contexto_protegido = $contextoHash;
                $solicitacao->submissao_protegida = $submissaoHash;
                $solicitacao->identidade_operacao_protegida = $identidade;
                $solicitacao->estado = 'recebida';
                $solicitacao->versao = 1;
                $solicitacao->correlacao = $correlacao;
                $solicitacao->recebida_em = CarbonImmutable::now()->utc();
                $solicitacao->save();

                // Envelope/outbox mínimo e sanitizado: duas intenções estáveis (CG e SG), sem qualquer conteúdo original.
                $finalidade = (string) config('recepcao.finalidade', 'aviso_privado_recepcao');
                $intencoes = [
                    ['papel' => 'CG', 'chave' => hash_hmac('sha256', 'recepcao:evento:'.$protocolo.':CG', $chave), 'finalidade' => $finalidade, 'destino' => 'aviso_privado_cg'],
                    ['papel' => 'SG', 'chave' => hash_hmac('sha256', 'recepcao:evento:'.$protocolo.':SG', $chave), 'finalidade' => $finalidade, 'destino' => 'aviso_privado_sg'],
                ];
                $this->validarIntencoes($intencoes);

                $evento = new EventoOutbox;
                $evento->tipo = self::TIPO_EVENTO;
                $evento->versao_contrato = (string) config('recepcao.versao_contrato', '1.0');
                $evento->chave_evento = hash_hmac('sha256', 'recepcao:evento:'.$protocolo, $chave);
                $evento->solicitacao_id = $solicitacao->getKey();
                $evento->ocorrido_em = CarbonImmutable::now()->utc();
                $evento->correlacao = $correlacao;
                $evento->categoria = $categoria;
                $evento->finalidade = $finalidade;
                $evento->setAttribute('intencoes', $intencoes);
                $evento->estado = 'pendente';
                $evento->save();

                $this->auditoria->registrar([
                    'usuario_id' => null,
                    'ator_tipo' => 'publico',
                    'ator_referencia' => 'visitante_anonimo',
                    'correlacao_id' => $correlacao,
                    'origem' => 'publico',
                    // Minimização: IP/agente não são gravados na trilha pública (evita PII desnecessária).
                    'ip_origem' => null,
                    'user_agent' => null,
                    'modulo' => 'recepcao',
                    'acao' => 'solicitacao.recebida',
                    'entidade' => 'solicitacoes_atendimento',
                    'entidade_id' => (string) $solicitacao->getKey(),
                    'depois' => [
                        'protocolo' => $protocolo, 'categoria' => $categoria, 'estado' => 'recebida', 'versao' => 1,
                        'outbox_tipo' => self::TIPO_EVENTO, 'intencoes_papeis' => ['CG', 'SG'],
                    ],
                ]);

                return ['protocolo' => $protocolo, 'reutilizada' => false, 'id' => (int) $solicitacao->getKey()];
            });
        } catch (QueryException $e) {
            // Corrida de reenvio: relê a submissão vencedora; mesma identidade devolve o mesmo protocolo, divergente conflita.
            $vencedora = SolicitacaoAtendimento::query()
                ->where('contexto_protegido', $contextoHash)
                ->where('submissao_protegida', $submissaoHash)
                ->first();
            if ($vencedora instanceof SolicitacaoAtendimento) {
                if (hash_equals((string) $vencedora->identidade_operacao_protegida, $identidade)) {
                    return ['protocolo' => (string) $vencedora->protocolo, 'reutilizada' => true];
                }
                throw new ConflitoRevisaoException('Já existe uma submissão confirmada com esta chave e conteúdo diferente.');
            }
            throw $e;
        }

        return ['protocolo' => $resultado['protocolo'], 'reutilizada' => $resultado['reutilizada']];
    }

    /**
     * Listagem administrativa sanitizada: apenas metadados de catálogo/estado — nunca assunto, relato ou contato.
     *
     * @return list<array<string, mixed>>
     */
    public function pendentesSanitizadas(int $limite = 100): array
    {
        $solicitacoes = SolicitacaoAtendimento::query()
            ->select(['id', 'protocolo', 'categoria', 'estado', 'versao', 'recebida_em'])
            ->with(['eventos' => fn ($q) => $q->select(['id', 'tipo', 'versao_contrato', 'solicitacao_id', 'ocorrido_em', 'correlacao', 'categoria', 'finalidade', 'intencoes', 'estado'])])
            ->orderByDesc('id')
            ->limit($limite)
            ->get();
        $saida = [];
        foreach ($solicitacoes as $s) {
            $evento = $s->eventos->first();
            $papeis = [];
            $intencoesRaw = $evento instanceof EventoOutbox ? $evento->getAttribute('intencoes') : null;
            if (is_array($intencoesRaw)) {
                foreach ($intencoesRaw as $intencao) {
                    if (is_array($intencao) && isset($intencao['papel'])) {
                        $papeis[] = (string) $intencao['papel'];
                    }
                }
            }
            $saida[] = [
                'protocolo' => (string) $s->protocolo,
                'categoria' => (string) $s->categoria,
                'estado' => (string) $s->estado,
                'versao' => (int) $s->versao,
                'recebida_em' => $this->formatarInstante($s->getAttribute('recebida_em'), 'd/m/Y H:i'),
                'outbox_estado' => $evento instanceof EventoOutbox ? (string) $evento->estado : 'ausente',
                'outbox_papeis' => $papeis,
            ];
        }

        return $saida;
    }

    /**
     * Leitor do contrato produtor (teste autorizado/controle): envelope pendente sem conteúdo sensível.
     *
     * @return array<string, mixed>
     */
    public function envelopePorProtocolo(string $protocolo): array
    {
        $solicitacao = SolicitacaoAtendimento::query()->select(['id', 'protocolo', 'categoria', 'estado', 'correlacao', 'recebida_em'])
            ->where('protocolo', $protocolo)->first();
        if (! $solicitacao instanceof SolicitacaoAtendimento) {
            throw new \InvalidArgumentException('Solicitação inexistente.');
        }
        $evento = EventoOutbox::query()->where('solicitacao_id', $solicitacao->getKey())->where('tipo', self::TIPO_EVENTO)->first();
        if (! $evento instanceof EventoOutbox) {
            throw new \InvalidArgumentException('Envelope ausente.');
        }
        $intencoesRaw = $evento->getAttribute('intencoes');
        $intencoes = is_array($intencoesRaw) ? $intencoesRaw : [];
        $this->validarIntencoes($intencoes);

        return [
            'id' => (int) $solicitacao->getKey(),
            'protocolo' => (string) $solicitacao->protocolo,
            'categoria' => (string) $solicitacao->categoria,
            'recebida_em' => $this->formatarInstante($solicitacao->getAttribute('recebida_em'), 'Y-m-d H:i:s'),
            'tipo' => (string) $evento->tipo,
            'versao_contrato' => (string) $evento->versao_contrato,
            'chave_evento' => (string) $evento->chave_evento,
            'ocorrido_em' => $this->formatarInstante($evento->getAttribute('ocorrido_em'), 'Y-m-d H:i:s'),
            'correlacao' => (string) $evento->correlacao,
            'finalidade' => (string) $evento->finalidade,
            'estado' => (string) $evento->estado,
            'intencoes' => $intencoes,
        ];
    }

    private function formatarInstante(mixed $valor, string $formato): string
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc()->format($formato);
        }
        if (is_string($valor) && $valor !== '') {
            return CarbonImmutable::parse($valor, 'UTC')->utc()->format($formato);
        }

        return '';
    }

    private function gerarProtocoloUnico(): string
    {
        for ($i = 0; $i < 6; $i++) {
            $protocolo = 'QNA-'.CarbonImmutable::now('UTC')->format('Ymd').'-'.strtoupper(Str::random(10));
            if (! SolicitacaoAtendimento::query()->where('protocolo', $protocolo)->exists()) {
                return $protocolo;
            }
        }

        throw new \RuntimeException('Não foi possível gerar protocolo único.');
    }

    private function contatoValido(string $contato): bool
    {
        if (filter_var($contato, FILTER_VALIDATE_EMAIL) !== false) {
            return true;
        }
        if (preg_match('/^\+?[0-9()\-\s]{8,20}$/', $contato) === 1) {
            $digitos = preg_replace('/\D+/', '', $contato) ?? '';

            return strlen($digitos) >= 8 && strlen($digitos) <= 15;
        }

        return false;
    }

    /** @param list<array<string, mixed>> $intencoes */
    private function validarIntencoes(array $intencoes): void
    {
        $papeis = [];
        $chaves = [];
        foreach ($intencoes as $intencao) {
            if (! isset($intencao['papel'], $intencao['chave'])) {
                throw new \RuntimeException('Envelope de outbox inválido.');
            }
            $papeis[] = (string) $intencao['papel'];
            $chaves[] = (string) $intencao['chave'];
        }
        sort($papeis);
        if ($papeis !== ['CG', 'SG'] || count(array_unique($chaves)) !== 2) {
            throw new \RuntimeException('Envelope deve conter intenções distintas e estáveis para CG e SG.');
        }
    }
}
