<?php

namespace App\Funcionalidades\Integracoes\Legado;

use App\Policies\DiagnosticoLegadoPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class DecisaoLegado
{
    private const DECISOES = ['confirmar', 'rejeitar', 'manter_distinto', 'adiar'];

    public function __construct(
        private readonly DiagnosticoLegadoPolicy $policy,
        private readonly RegistroDiagnostico $registro,
    ) {}

    /**
     * @param  list<string>  $candidatos
     * @param  list<string>  $evidencias
     * @return array{decisao_id: string, revisao: int, idempotente: bool, estado: string}
     */
    public function registrar(
        string $saida,
        string $ancora,
        string $pacoteId,
        string $pacoteSha,
        string $autorizacoes,
        string $operador,
        int $revisaoEsperada,
        string $achadoId,
        string $decisao,
        string $motivo,
        array $evidencias,
        array $candidatos,
        string $chaveIdempotencia,
        ?string $substituiDe = null,
    ): array {
        if (config('legado.producao_habilitada', false) !== true) {
            throw new DiagnosticoLegadoException('Gates E3-A/P/T/N/H abertos: revisão real bloqueada; use ensaio sintético homologado.', 'GATES_ABERTOS');
        }
        $this->validarId($operador, 'operador');
        $this->validarId($pacoteId, 'pacote');
        $this->validarId($chaveIdempotencia, 'chave_idempotencia');
        if (preg_match('/^[0-9a-f]{64}$/', $pacoteSha) !== 1 || $revisaoEsperada < 1) {
            throw new DiagnosticoLegadoException('Revisão ou manifesto esperado inválido.', 'REVISAO_INVALIDA');
        }
        if (! in_array($decisao, self::DECISOES, true)) {
            throw new DiagnosticoLegadoException('Decisão inválida.', 'DECISAO_INVALIDA');
        }
        if (trim($motivo) === '' || $evidencias === [] || array_filter($evidencias, static fn (string $e): bool => trim($e) === '') !== []) {
            throw new DiagnosticoLegadoException('Decisão exige motivo e evidência mínima.', 'MOTIVO_EVIDENCIA_OBRIGATORIOS');
        }
        if ($decisao === 'confirmar' && $candidatos === []) {
            throw new DiagnosticoLegadoException('Confirmação exige alvo inequívoco selecionado.', 'ALVO_OBRIGATORIO');
        }
        $saidaValida = GuardaCaminhos::raizExistente($saida, 'saída');
        $ancoraValida = GuardaCaminhos::raizExistente($ancora, 'âncora');
        $raizes = [(string) realpath($saidaValida), (string) realpath($ancoraValida)];
        $this->garantirExterno($autorizacoes, $raizes);
        $agora = CarbonImmutable::now('UTC');
        $autorizacaoRefs = [];
        $revalidacao = [];
        try {
            $authMeta = $this->policy->autorizar($operador, 'revisar', 'fontes.json', 'metadados', $autorizacoes, $raizes, $agora, null, $pacoteSha);
            $autorizacaoRefs[] = $authMeta['autorizacao_id'];
            $revalidacao[] = ['fonte_id' => 'fontes.json', 'classe_acesso' => 'metadados', 'acao' => 'revisar', 'autorizacao_id' => $authMeta['autorizacao_id'], 'prova_hash' => $authMeta['prova_hash']];
        } catch (AutorizacaoLegadoException $e) {
            $this->negativa($ancoraValida, $pacoteId, $operador, $agora, $e->codigo());
            throw $e;
        }

        $aberto = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
        if ($aberto['manifesto_sha256'] !== $pacoteSha) {
            throw new DiagnosticoLegadoException('Prova não vincula o manifesto atual do pacote.', 'PACOTE_ALTERADO');
        }
        $manifestoAnterior = $aberto['manifesto'];
        $manifestoSha = $aberto['manifesto_sha256'];
        $analiseRaw = $aberto['artefatos_conteudo']['analise'] ?? null;
        $decisoesRaw = (string) ($aberto['artefatos_conteudo']['decisoes'] ?? '');
        if ($aberto['revisao'] !== $revisaoEsperada) {
            $existentesReplay = $this->lerCadeia($decisoesRaw);
            foreach ($existentesReplay as $existenteReplay) {
                if (($existenteReplay['chave_idempotencia'] ?? null) === $chaveIdempotencia) {
                    $canonicoAtual = JsonCanonico::codificar([
                        'achado_id' => $achadoId, 'decisao' => $decisao, 'candidatos' => array_values(array_unique($candidatos)),
                        'motivo' => Redator::texto($motivo),
                        'evidencias' => array_map(static fn (string $e): string => Redator::texto($e), $evidencias),
                        'substitui' => $substituiDe,
                    ]);
                    $canonicoExistente = JsonCanonico::codificar([
                        'achado_id' => $existenteReplay['achado_id'] ?? null, 'decisao' => $existenteReplay['decisao'] ?? null,
                        'candidatos' => $existenteReplay['candidatos_selecionados_refs'] ?? [], 'motivo' => $existenteReplay['motivo'] ?? null,
                        'evidencias' => $existenteReplay['evidencia_refs'] ?? [], 'substitui' => $existenteReplay['substitui_decisao_id'] ?? null,
                    ]);
                    if ($canonicoAtual !== $canonicoExistente) {
                        throw new DiagnosticoLegadoException('Chave de idempotência repetida com conteúdo divergente.', 'CHAVE_DIVERGENTE');
                    }

                    return ['decisao_id' => (string) $existenteReplay['decisao_id'], 'revisao' => (int) $aberto['revisao'], 'idempotente' => true, 'estado' => (string) ($manifestoAnterior['estado'] ?? 'parcial')];
                }
            }
            throw new DiagnosticoLegadoException('Revisão do pacote obsoleta.', 'REVISAO_OBSOLETA');
        }
        $mapaRaw = $aberto['artefatos_conteudo']['mapa'] ?? null;
        if (! is_string($analiseRaw) || ! is_string($mapaRaw)) {
            throw new DiagnosticoLegadoException('Pacote sem análise/mapa versionados.', 'PACOTE_INCOMPLETO');
        }
        $achados = $aberto['artefatos']['analise'] ?? [];
        $achado = null;
        foreach ($achados as $item) {
            if (($item['achado_id'] ?? null) === $achadoId) {
                $achado = $item;
                break;
            }
        }
        if ($achado === null) {
            throw new DiagnosticoLegadoException('Achado não encontrado na análise do pacote.', 'ACHADO_NAO_ENCONTRADO');
        }
        $fontesMapa = [];
        $mapaDoc = json_decode($mapaRaw, true);
        if (is_array($mapaDoc) && is_array($mapaDoc['fontes'] ?? null)) {
            foreach ($mapaDoc['fontes'] as $fonteMapa) {
                if (is_array($fonteMapa) && is_string($fonteMapa['fonte_id'] ?? null) && is_string($fonteMapa['classe_acesso'] ?? null)) {
                    $fontesMapa[$fonteMapa['fonte_id']] = $fonteMapa['classe_acesso'];
                }
            }
        }
        $fonteId = (string) ($achado['fonte_id'] ?? '');
        $classe = $fontesMapa[$fonteId] ?? null;
        if ($classe === null) {
            throw new DiagnosticoLegadoException('Fonte do achado sem classe no mapa.', 'MAPA_INVALIDO');
        }
        try {
            $authFonte = $this->policy->autorizar($operador, 'revisar', $fonteId, $classe, $autorizacoes, $raizes, $agora, null, $pacoteSha);
            $autorizacaoRefs[] = $authFonte['autorizacao_id'];
            $revalidacao[] = ['fonte_id' => $fonteId, 'classe_acesso' => $classe, 'acao' => 'revisar', 'autorizacao_id' => $authFonte['autorizacao_id'], 'prova_hash' => $authFonte['prova_hash']];
        } catch (AutorizacaoLegadoException $e) {
            $this->negativa($ancoraValida, $pacoteId, $operador, $agora, $e->codigo());
            throw $e;
        }

        $locaisPermitidos = [];
        foreach ((array) ($achado['localizadores_origem'] ?? []) as $local) {
            if (is_string($local)) {
                $locaisPermitidos[] = $local;
            } elseif (is_array($local) && isset($local['linha'])) {
                $locaisPermitidos[] = 'linha:'.$local['linha'];
            }
        }
        foreach ($candidatos as $candidato) {
            if ($candidato === '' || ! in_array($candidato, $locaisPermitidos, true)) {
                throw new DiagnosticoLegadoException('Candidato selecionado não pertence ao achado.', 'ALVO_ESTRANHO');
            }
        }
        $candidatosUnicos = array_values(array_unique($candidatos));
        sort($candidatosUnicos);

        $decisoes = $this->lerCadeia($decisoesRaw);
        $chaveCanonica = JsonCanonico::codificar([
            'achado_id' => $achadoId,
            'decisao' => $decisao,
            'candidatos' => $candidatosUnicos,
            'motivo' => Redator::texto($motivo),
            'evidencias' => array_map(static fn (string $e): string => Redator::texto($e), $evidencias),
            'substitui' => $substituiDe,
        ]);
        foreach ($decisoes as $existente) {
            if (($existente['chave_idempotencia'] ?? null) === $chaveIdempotencia) {
                $existenteCanonico = JsonCanonico::codificar([
                    'achado_id' => $existente['achado_id'] ?? null,
                    'decisao' => $existente['decisao'] ?? null,
                    'candidatos' => $existente['candidatos_selecionados_refs'] ?? [],
                    'motivo' => $existente['motivo'] ?? null,
                    'evidencias' => $existente['evidencia_refs'] ?? [],
                    'substitui' => $existente['substitui_decisao_id'] ?? null,
                ]);
                if ($existenteCanonico !== $chaveCanonica) {
                    throw new DiagnosticoLegadoException('Chave de idempotência repetida com conteúdo divergente.', 'CHAVE_DIVERGENTE');
                }

                return ['decisao_id' => (string) $existente['decisao_id'], 'revisao' => (int) $existente['versao_esperada'], 'idempotente' => true, 'estado' => (string) ($manifestoAnterior['estado'] ?? 'parcial')];
            }
        }
        if ($substituiDe !== null) {
            $existeSubstituida = false;
            foreach ($decisoes as $existente) {
                if (($existente['decisao_id'] ?? null) === $substituiDe) {
                    $existeSubstituida = true;
                }
            }
            if (! $existeSubstituida) {
                throw new DiagnosticoLegadoException('Decisão substituída não existe na cadeia.', 'SUBSTITUICAO_INVALIDA');
            }
        }
        $sequencia = count($decisoes) + 1;
        $anterior = $decisoes === [] ? null : (string) $decisoes[count($decisoes) - 1]['registro_hash'];
        $base = [
            'schema_version' => '1.0.0',
            'achado_id' => $achadoId,
            'proposta_ref' => 'proposta:'.$achadoId,
            'candidatos_selecionados_refs' => $candidatosUnicos,
            'sequencia' => $sequencia,
            'anterior_hash' => $anterior,
            'versao_esperada' => $revisaoEsperada,
            'decisao' => $decisao,
            'autor_ref' => $operador,
            'autorizacao_ref' => $authFonte['autorizacao_id'],
            'ocorrido_em' => $agora->format('Y-m-d\TH:i:s\Z'),
            'motivo' => Redator::texto($motivo),
            'evidencia_refs' => array_map(static fn (string $e): string => Redator::texto($e), $evidencias),
            'snapshot_sha256' => $achado['snapshot_sha256'] ?? null,
            'mapa_versao' => (string) ($achado['mapa_versao'] ?? ''),
            'regras_versao' => (string) ($achado['regras_versao'] ?? ''),
            'substitui_decisao_id' => $substituiDe,
            'chave_idempotencia' => $chaveIdempotencia,
        ];
        $decisaoId = 'DEC-'.substr(hash('sha256', JsonCanonico::codificar($base)), 0, 20);
        $registro = array_merge($base, ['decisao_id' => $decisaoId]);
        $registro['registro_hash'] = hash('sha256', JsonCanonico::codificar($registro));
        $linhas = array_merge($decisoes, [$registro]);
        $decisoesConteudo = '';
        foreach ($linhas as $linha) {
            $decisoesConteudo .= JsonCanonico::codificar($linha)."\n";
        }
        $decisoesRawAnterior = $decisoesRaw;

        $artefatos = [];
        foreach (['inventario', 'pendencias', 'resumo', 'mapa', 'analise'] as $id) {
            $conteudo = $aberto['artefatos_conteudo'][$id] ?? null;
            if (! is_string($conteudo)) {
                throw new DiagnosticoLegadoException('Artefato obrigatório do pacote ausente.', 'MANIFESTO_INVALIDO');
            }
            $tipo = match ($id) {
                'inventario', 'pendencias', 'analise' => 'jsonl',
                'mapa' => 'mapa',
                default => 'csv_resumo',
            };
            $arquivo = match ($id) {
                'inventario' => 'inventario.jsonl',
                'pendencias' => 'pendencias.jsonl',
                'resumo' => 'resumo.csv',
                'mapa' => 'mapa.json',
                default => 'analise.jsonl',
            };
            $artefatos[] = ['id' => $id, 'tipo' => $tipo, 'arquivo' => $arquivo, 'conteudo' => $conteudo];
        }
        $artefatos[] = ['id' => 'decisoes', 'tipo' => 'jsonl', 'arquivo' => 'decisoes.jsonl', 'conteudo' => $decisoesConteudo, 'registros' => count($linhas)];

        $manifestoBase = $manifestoAnterior;
        unset($manifestoBase['criado_em'], $manifestoBase['revisao'], $manifestoBase['anterior_hash'], $manifestoBase['artefatos']);
        $manifestoBase['execucao_id'] = (string) Str::uuid();
        $manifestoBase['operador_ref'] = $operador;
        $manifestoBase['parametros_hash'] = hash('sha256', JsonCanonico::codificar(['decisoes_versao' => '1.0.0', 'analise_sha256' => hash('sha256', $analiseRaw), 'mapa_versao' => (string) ($manifestoAnterior['mapa_versao'] ?? '')]));
        $manifestoBase['autorizacao_refs'] = array_values(array_unique(array_merge((array) $manifestoAnterior['autorizacao_refs'], $autorizacaoRefs)));
        $manifestoBase['estado'] = $this->estadoFinal($achados, $linhas, (bool) ($manifestoAnterior['mapa_completo'] ?? false));
        $manifestoBase['decisoes_versao'] = '1.0.0';

        $revalidar = function () use ($revalidacao, $operador, $autorizacoes, $raizes, $saidaValida, $ancoraValida, $pacoteId, $revisaoEsperada, $manifestoSha, $analiseRaw, $mapaRaw, $decisoesRawAnterior, $pacoteSha): void {
            $agora = CarbonImmutable::now('UTC');
            foreach ($revalidacao as $item) {
                $auth = $this->policy->autorizar($operador, $item['acao'], $item['fonte_id'], $item['classe_acesso'], $autorizacoes, $raizes, $agora, null, $pacoteSha);
                if ($auth['autorizacao_id'] !== $item['autorizacao_id'] || $auth['prova_hash'] !== $item['prova_hash']) {
                    throw new AutorizacaoLegadoException('Autorização divergente na gravação da decisão.', 'AUTORIZACAO_ESCOPO');
                }
            }
            $atual = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
            if ($atual['revisao'] !== $revisaoEsperada) {
                throw new DiagnosticoLegadoException('Revisão do pacote mudou durante a decisão.', 'REVISAO_OBSOLETA');
            }
            if ($atual['manifesto_sha256'] !== $manifestoSha) {
                throw new DiagnosticoLegadoException('Pacote alterado durante a decisão.', 'PACOTE_ALTERADO');
            }
            if (($atual['artefatos_conteudo']['analise'] ?? null) !== $analiseRaw || ($atual['artefatos_conteudo']['mapa'] ?? null) !== $mapaRaw || (string) ($atual['artefatos_conteudo']['decisoes'] ?? '') !== $decisoesRawAnterior) {
                throw new DiagnosticoLegadoException('Artefatos alterados durante a decisão.', 'CADEIA_CORROMPIDA');
            }
        };
        $trilha = app(TrilhaDiagnostico::class);
        $trilha->registrar($operador, 'decisao_validada', 'cli', $decisaoId, $manifestoBase['execucao_id'], 'Decisão humana registrada com alvo, motivo e evidência.', 'confirmado', $agora);
        $manifesto = $this->registro->publicar($manifestoBase, $artefatos, $trilha, $saidaValida, $ancoraValida, $revalidar);

        return ['decisao_id' => $decisaoId, 'revisao' => (int) $manifesto['revisao'], 'idempotente' => false, 'estado' => (string) $manifesto['estado']];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lerCadeia(string $conteudo): array
    {
        $decisoes = [];
        $anterior = null;
        $seq = 0;
        foreach (preg_split('/\r\n|\r|\n/', $conteudo) ?: [] as $linha) {
            if ($linha === '') {
                continue;
            }
            $item = json_decode($linha, true);
            if (! is_array($item)) {
                throw new DiagnosticoLegadoException('Cadeia de decisões inválida.', 'CADEIA_DECISOES_INVALIDA');
            }
            $seq++;
            if (($item['sequencia'] ?? null) !== $seq || ($item['anterior_hash'] ?? null) !== $anterior) {
                throw new DiagnosticoLegadoException('Cadeia de decisões truncada ou reordenada.', 'CADEIA_DECISOES_INVALIDA');
            }
            $hash = $item['registro_hash'] ?? null;
            unset($item['registro_hash']);
            if (! is_string($hash) || ! hash_equals($hash, hash('sha256', JsonCanonico::codificar($item)))) {
                throw new DiagnosticoLegadoException('Hash de decisão divergente.', 'CADEIA_DECISOES_INVALIDA');
            }
            $anterior = $hash;
            $decisoes[] = array_merge($item, ['registro_hash' => $hash]);
        }

        return $decisoes;
    }

    /**
     * @param  list<array<string, mixed>>  $achados
     * @param  list<array<string, mixed>>  $decisoes
     */
    private function estadoFinal(array $achados, array $decisoes, bool $mapaCompleto): string
    {
        if (! $mapaCompleto || $achados === []) {
            return 'parcial';
        }
        $ultimas = [];
        foreach ($decisoes as $decisao) {
            if (is_string($decisao['achado_id'] ?? null)) {
                $ultimas[$decisao['achado_id']] = (string) ($decisao['decisao'] ?? '');
            }
        }
        foreach ($achados as $achado) {
            $id = (string) ($achado['achado_id'] ?? '');
            if (! isset($ultimas[$id]) || $ultimas[$id] === 'adiar') {
                return 'parcial';
            }
        }

        return 'diagnostico_conferido';
    }

    private function validarId(string $valor, string $rotulo): void
    {
        if (trim($valor) === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $valor) !== 1 || preg_match('/[A-Za-z]/', $valor) !== 1 || Redator::texto($valor) !== $valor) {
            throw new DiagnosticoLegadoException("Identificador de {$rotulo} inválido.", strtoupper($rotulo).'_INVALIDO');
        }
    }

    /** @param list<string> $raizes */
    private function garantirExterno(string $autorizacoes, array $raizes): void
    {
        if ($autorizacoes === '' || str_contains($autorizacoes, "\0") || str_contains($autorizacoes, '\\')) {
            throw new AutorizacaoLegadoException('Caminho do registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
        }
        $real = realpath($autorizacoes);
        if ($real === false) {
            throw new AutorizacaoLegadoException('Registro de autorizações ausente.', 'AUTORIZACAO_AUSENTE');
        }
        foreach ($raizes as $raiz) {
            if ($real === $raiz || str_starts_with($real, rtrim($raiz, '/').'/')) {
                throw new AutorizacaoLegadoException('Registro de autorizações deve ser externo às raízes de dados.', 'AUTORIZACAO_INVALIDA');
            }
        }
    }

    private function negativa(string $ancora, string $pacoteId, string $operador, CarbonImmutable $agora, string $codigo): void
    {
        $this->registro->registrarNegativa($ancora, $pacoteId, [
            'ocorrido_em' => $agora->format('Y-m-d\TH:i:s\Z'),
            'pacote_id' => $pacoteId,
            'operador_ref' => $operador,
            'acao' => 'revisar',
            'resultado' => 'negado',
            'motivo_codigo' => $codigo,
        ]);
    }
}
