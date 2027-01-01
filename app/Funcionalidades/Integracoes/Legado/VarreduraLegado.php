<?php

namespace App\Funcionalidades\Integracoes\Legado;

use App\Policies\DiagnosticoLegadoPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class VarreduraLegado
{
    public function __construct(
        private readonly DiagnosticoLegadoPolicy $policy,
        private readonly RegistroDiagnostico $registro,
        private readonly CorrespondenciaLegado $correspondencia,
    ) {}

    /**
     * @return array{analise_versao: string, revisao: int, achados: int, fontes: int, estado: string}
     */
    public function executar(
        string $saida,
        string $ancora,
        string $pacoteId,
        string $entrada,
        string $pacoteSha,
        string $autorizacoes,
        string $operador,
        int $revisaoEsperada,
    ): array {
        if (config('legado.producao_habilitada', false) !== true) {
            throw new DiagnosticoLegadoException('Gates E3-A/F/P/T abertos: análise real bloqueada; use ensaio sintético homologado.', 'GATES_ABERTOS');
        }
        $this->validarId($operador, 'operador');
        $this->validarId($pacoteId, 'pacote');
        if (preg_match('/^[0-9a-f]{64}$/', $pacoteSha) !== 1) {
            throw new DiagnosticoLegadoException('Manifesto do pacote não vinculado.', 'PACOTE_INVALIDO');
        }
        if ($revisaoEsperada < 1) {
            throw new DiagnosticoLegadoException('Revisão esperada inválida.', 'REVISAO_INVALIDA');
        }
        $saidaValida = GuardaCaminhos::raizExistente($saida, 'saída');
        $ancoraValida = GuardaCaminhos::raizExistente($ancora, 'âncora');
        $entradaValida = GuardaCaminhos::raizExistente($entrada, 'entrada');
        $raizes = [(string) realpath($saidaValida), (string) realpath($ancoraValida), (string) realpath($entradaValida)];
        $this->garantirExterno($autorizacoes, $raizes);
        $limite = (int) (config('legado.limites.bytes_arquivo') ?? 524288);

        $agora = CarbonImmutable::now('UTC');
        $autorizacaoRefs = [];
        $revalidacao = [];
        try {
            $authMeta = $this->policy->autorizar($operador, 'analisar', 'fontes.json', 'metadados', $autorizacoes, $raizes, $agora, null, $pacoteSha);
            $autorizacaoRefs[] = $authMeta['autorizacao_id'];
            $revalidacao[] = ['fonte_id' => 'fontes.json', 'classe_acesso' => 'metadados', 'acao' => 'analisar', 'autorizacao_id' => $authMeta['autorizacao_id'], 'prova_hash' => $authMeta['prova_hash']];
        } catch (AutorizacaoLegadoException $e) {
            $this->negativa($ancoraValida, $pacoteId, $operador, $agora, $e->codigo());
            throw $e;
        }

        $aberto = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
        if ($aberto['manifesto_sha256'] !== $pacoteSha) {
            throw new DiagnosticoLegadoException('Prova não vincula o manifesto atual do pacote.', 'PACOTE_ALTERADO');
        }
        if ($aberto['revisao'] !== $revisaoEsperada) {
            throw new DiagnosticoLegadoException('Revisão do pacote obsoleta.', 'REVISAO_OBSOLETA');
        }
        $manifestoAnterior = $aberto['manifesto'];
        $manifestoSha = $aberto['manifesto_sha256'];
        $mapaRaw = $aberto['artefatos_conteudo']['mapa'] ?? null;
        if (! is_string($mapaRaw) || ($manifestoAnterior['mapa_versao'] ?? null) === null) {
            throw new DiagnosticoLegadoException('Análise exige mapa versionado da Story 3.2.', 'MAPA_AUSENTE');
        }
        $mapa = json_decode($mapaRaw, true);
        if (! is_array($mapa) || ! is_array($mapa['fontes'] ?? null) || ! is_array($mapa['itens'] ?? null)) {
            throw new DiagnosticoLegadoException('Mapa do pacote inválido.', 'MAPA_INVALIDO');
        }
        $inventario = $aberto['artefatos']['inventario'] ?? [];
        if ($inventario === []) {
            throw new DiagnosticoLegadoException('Inventário do pacote ausente.', 'INVENTARIO_INDISPONIVEL');
        }
        $mapaSha = hash('sha256', $mapaRaw);
        $mapaAnteriorRaw = $mapaRaw;
        try {
            foreach ($mapa['fontes'] as $fonteMapa) {
                $fonteId = is_array($fonteMapa) ? ($fonteMapa['fonte_id'] ?? null) : null;
                $classe = is_array($fonteMapa) ? ($fonteMapa['classe_acesso'] ?? null) : null;
                if (! is_string($fonteId) || ! is_string($classe)) {
                    throw new DiagnosticoLegadoException('Fonte do mapa inválida.', 'MAPA_INVALIDO');
                }
                $auth = $this->policy->autorizar($operador, 'analisar', $fonteId, $classe, $autorizacoes, $raizes, $agora, null, $pacoteSha);
                $autorizacaoRefs[] = $auth['autorizacao_id'];
                $revalidacao[] = ['fonte_id' => $fonteId, 'classe_acesso' => $classe, 'acao' => 'analisar', 'autorizacao_id' => $auth['autorizacao_id'], 'prova_hash' => $auth['prova_hash']];
            }
        } catch (AutorizacaoLegadoException $e) {
            $this->negativa($ancoraValida, $pacoteId, $operador, $agora, $e->codigo());
            throw $e;
        }

        $arquivosPorFonte = [];
        $colunasPorItem = [];
        $relacoesPorFonte = [];
        $formulasPorFonte = [];
        foreach ($inventario as $item) {
            if (! is_string($item['item_id'] ?? null) || ! is_string($item['fonte_id'] ?? null)) {
                continue;
            }
            $fonteId = $item['fonte_id'];
            $tipo = (string) ($item['tipo'] ?? '');
            if ($tipo === 'arquivo') {
                $arquivosPorFonte[$fonteId][(int) substr($item['item_id'], (int) strrpos($item['item_id'], ':') + 1)] = $item;
            } elseif ($tipo === 'coluna') {
                $colunasPorItem[$item['item_id']] = $item;
            } elseif ($tipo === 'relacionamento') {
                $relacoesPorFonte[$fonteId][] = $item;
            } elseif ($tipo === 'formula') {
                $formulasPorFonte[$fonteId][] = $item;
            }
        }
        $mapaPorItem = [];
        foreach ($mapa['itens'] as $itemMapa) {
            if (! is_array($itemMapa) || ! is_array($itemMapa['item_origem_ids'] ?? null)) {
                continue;
            }
            foreach ($itemMapa['item_origem_ids'] as $idOrigem) {
                if (is_string($idOrigem)) {
                    $mapaPorItem[$idOrigem] = $itemMapa;
                }
            }
        }

        $achados = [];
        $contagens = [];
        $fontesMapa = [];
        foreach ($mapa['fontes'] as $fonteMapa) {
            if (! is_string($fonteMapa['fonte_id'] ?? null)) {
                continue;
            }
            $fonteId = $fonteMapa['fonte_id'];
            $fontesMapa[] = $fonteId;
            $linhasLidas = 0;
            $linhasAnalisadas = 0;
            $arquivos = $arquivosPorFonte[$fonteId] ?? [];
            ksort($arquivos);
            foreach ($arquivos as $arquivoItem) {
                $relativo = (string) ($arquivoItem['localizador'] ?? '');
                if ($relativo === '') {
                    continue;
                }
                try {
                    $caminho = GuardaCaminhos::resolverRelativoSeguro($entradaValida, $relativo, true);
                    $leitura = GuardaCaminhos::lerArquivoEstavel($caminho, $limite);
                } catch (DiagnosticoLegadoException) {
                    continue;
                }
                $linhas = $this->linhasCsv($leitura['conteudo'], is_array($arquivoItem['dialeto_csv'] ?? null) ? $arquivoItem['dialeto_csv'] : []);
                $cabecalho = $arquivoItem['formato'] === 'csv' && (bool) (($arquivoItem['dialeto_csv']['cabecalho'] ?? true));
                if ($cabecalho && $linhas !== []) {
                    array_shift($linhas);
                }
                $linhasLidas += count($linhas);
                $linhasAnalisadas += count($linhas);
                $registrosNome = [];
                foreach ($linhas as $indiceLinha => $linha) {
                    $linhaLogica = $indiceLinha + ($cabecalho ? 2 : 1);
                    $valoresLinha = [];
                    foreach ($colunasPorItem as $itemId => $coluna) {
                        if ($coluna['fonte_id'] !== $fonteId || ! str_contains($itemId, ':coluna:'.array_search($arquivoItem, $arquivos, true).':')) {
                            continue;
                        }
                        $colIdx = (int) ($coluna['coluna_indice'] ?? 0);
                        $valor = $linha[$colIdx] ?? '';
                        $valoresLinha[$itemId] = $valor;
                        $entradaMapa = $mapaPorItem[$itemId] ?? null;
                        if ($entradaMapa === null) {
                            continue;
                        }
                        $achado = $this->validarCelula($fonteId, $coluna, $coluna['snapshot_sha256'] ?? null, $linhaLogica, $colIdx, $valor, $entradaMapa, $manifestoAnterior);
                        if ($achado !== null) {
                            $achados[$achado['achado_id']] = $achado;
                        }
                        if (($entradaMapa['categoria_semantica'] ?? null) === 'pessoa' || $entradaMapa['categoria_semantica'] === 'nome_historico') {
                            $registrosNome[] = ['ref' => 'linha:'.$linhaLogica, 'nome' => $valor, 'raw' => $valoresLinha];
                        }
                    }
                    if (count($valoresLinha) > 1 && count(array_unique(array_values($valoresLinha))) === 1) {
                        $achado = $this->novoAchado($fonteId, $coluna['snapshot_sha256'] ?? null, $manifestoAnterior, 'DUPLICIDADE_LINHA', 'aviso', 'duplicidade', ['linha:'.$linhaLogica], [], ['linha com valores idênticos aos demais campos mapeados'], 'media');
                        $achados[$achado['achado_id']] = $achado;
                    }
                }
                $achadosNome = $this->correspondencia->candidatos($registrosNome, ['nome']);
                foreach ($achadosNome as $candidato) {
                    if (count($candidato['candidato_refs']) < 2) {
                        continue;
                    }
                    $achado = $this->novoAchado($fonteId, $arquivoItem['snapshot_sha256'] ?? null, $manifestoAnterior, 'HOMONIMO_AMBIGUO', 'ambiguidade', 'correspondencia', $candidato['candidato_refs'], ['nome_normalizado'], $candidato['razoes'], $candidato['confianca'], 'pendente');
                    $achados[$achado['achado_id']] = $achado;
                }
            }
            foreach ($relacoesPorFonte[$fonteId] ?? [] as $relacao) {
                if (! is_string($relacao['origem_relacionada'] ?? null) || ! is_string($relacao['destino_relacionado'] ?? null)) {
                    $achado = $this->novoAchado($fonteId, $relacao['snapshot_sha256'] ?? null, $manifestoAnterior, 'RELACIONAMENTO_INCONSISTENTE', 'erro', 'relacionamento', [$relacao['item_id']], [], ['relacionamento sem origem ou destino'], 'alta');
                    $achados[$achado['achado_id']] = $achado;
                }
            }
            foreach ($formulasPorFonte[$fonteId] ?? [] as $formula) {
                if (! is_string($formula['expressao_redigida'] ?? null) || ! is_string($formula['criterio_comparacao'] ?? null)) {
                    $achado = $this->novoAchado($fonteId, $formula['snapshot_sha256'] ?? null, $manifestoAnterior, 'FORMULA_SEM_CRITERIO', 'erro', 'formula', [$formula['item_id']], [], ['fórmula sem expressão ou critério de comparação'], 'alta');
                    $achados[$achado['achado_id']] = $achado;
                }
            }
            $contagens[$fonteId] = [
                'fonte_id' => $fonteId,
                'classe_acesso' => (string) ($fonteMapa['classe_acesso'] ?? 'servico'),
                'linhas_lidas' => $linhasLidas,
                'linhas_analisadas' => $linhasAnalisadas,
                'linhas_com_erro' => 0,
                'linhas_nao_analisadas' => 0,
                'achados' => 0,
                'decisoes' => 0,
                'pendencias' => 0,
                'cobertura' => 'completa',
            ];
        }
        ksort($achados);
        $achadosLista = array_values($achados);
        foreach ($achadosLista as $achado) {
            $contagens[$achado['fonte_id']]['achados']++;
            $contagens[$achado['fonte_id']]['pendencias']++;
        }
        usort($contagens, static fn (array $a, array $b): int => strcmp($a['fonte_id'], $b['fonte_id']));
        $analiseJsonl = '';
        foreach ($achadosLista as $achado) {
            $analiseJsonl .= JsonCanonico::codificar($achado)."\n";
        }
        $paramHash = hash('sha256', JsonCanonico::codificar([
            'algoritmo' => 'legado-analise-1.0.0',
            'mapa_versao' => (string) $manifestoAnterior['mapa_versao'],
            'mapa_sha256' => $mapaSha,
            'regras_versao' => (string) $manifestoAnterior['regras_versao'],
        ]));
        $artefatos = [];
        foreach (['inventario', 'pendencias', 'resumo', 'mapa'] as $id) {
            $conteudo = $aberto['artefatos_conteudo'][$id] ?? null;
            if (! is_string($conteudo)) {
                throw new DiagnosticoLegadoException('Artefato obrigatório do pacote ausente.', 'MANIFESTO_INVALIDO');
            }
            $tipo = in_array($id, ['inventario', 'pendencias'], true) ? 'jsonl' : ($id === 'mapa' ? 'mapa' : 'csv_resumo');
            $arquivo = match ($id) {
                'inventario' => 'inventario.jsonl',
                'pendencias' => 'pendencias.jsonl',
                'resumo' => 'resumo.csv',
                default => 'mapa.json',
            };
            $artefatos[] = ['id' => $id, 'tipo' => $tipo, 'arquivo' => $arquivo, 'conteudo' => $conteudo];
        }
        $artefatos[] = ['id' => 'analise', 'tipo' => 'jsonl', 'arquivo' => 'analise.jsonl', 'conteudo' => $analiseJsonl, 'registros' => count($achadosLista)];

        $manifestoBase = $manifestoAnterior;
        unset($manifestoBase['criado_em'], $manifestoBase['revisao'], $manifestoBase['anterior_hash'], $manifestoBase['artefatos']);
        $manifestoBase['execucao_id'] = (string) Str::uuid();
        $manifestoBase['operador_ref'] = $operador;
        $manifestoBase['parametros_hash'] = $paramHash;
        $manifestoBase['autorizacao_refs'] = array_values(array_unique(array_merge((array) $manifestoAnterior['autorizacao_refs'], $autorizacaoRefs)));
        $manifestoBase['estado'] = 'parcial';
        $manifestoBase['contagens_por_fonte'] = $contagens;
        $manifestoBase['analise_versao'] = '1.0.0';

        $revalidar = function () use ($revalidacao, $operador, $autorizacoes, $raizes, $saidaValida, $ancoraValida, $pacoteId, $revisaoEsperada, $manifestoSha, $mapaAnteriorRaw, $pacoteSha): void {
            $agora = CarbonImmutable::now('UTC');
            foreach ($revalidacao as $item) {
                $auth = $this->policy->autorizar($operador, $item['acao'], $item['fonte_id'], $item['classe_acesso'], $autorizacoes, $raizes, $agora, null, $pacoteSha);
                if ($auth['autorizacao_id'] !== $item['autorizacao_id'] || $auth['prova_hash'] !== $item['prova_hash']) {
                    throw new AutorizacaoLegadoException('Autorização divergente na gravação da análise.', 'AUTORIZACAO_ESCOPO');
                }
            }
            $atual = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
            if ($atual['revisao'] !== $revisaoEsperada) {
                throw new DiagnosticoLegadoException('Revisão do pacote mudou durante a análise.', 'REVISAO_OBSOLETA');
            }
            if ($atual['manifesto_sha256'] !== $manifestoSha) {
                throw new DiagnosticoLegadoException('Pacote alterado durante a análise.', 'PACOTE_ALTERADO');
            }
            if (($atual['artefatos_conteudo']['mapa'] ?? null) !== $mapaAnteriorRaw) {
                throw new DiagnosticoLegadoException('Mapa alterado durante a análise.', 'MAPA_ALTERADO');
            }
        };
        $trilha = app(TrilhaDiagnostico::class);
        $trilha->registrar($operador, 'analise_validada', 'cli', 'analise@1.0.0', $manifestoBase['execucao_id'], 'Análise determinística produzida sobre snapshot e mapa versionados.', 'confirmado', $agora);
        $manifesto = $this->registro->publicar($manifestoBase, $artefatos, $trilha, $saidaValida, $ancoraValida, $revalidar);

        return ['analise_versao' => '1.0.0', 'revisao' => (int) $manifesto['revisao'], 'achados' => count($achadosLista), 'fontes' => count($fontesMapa), 'estado' => 'parcial'];
    }

    /**
     * @param  array<string, mixed>  $coluna
     * @param  array<string, mixed>  $mapa
     * @param  array<string, mixed>  $manifesto
     * @return array<string, mixed>|null
     */
    private function validarCelula(string $fonteId, array $coluna, mixed $snapshot, int $linha, int $colunaIdx, string $valor, array $mapa, array $manifesto): ?array
    {
        $tipo = (string) ($mapa['tipo'] ?? 'texto');
        $nulidade = (string) ($mapa['nulidade'] ?? 'opcional');
        $localizador = ['linha' => $linha, 'campo' => $coluna['coluna_nome'] ?? '', 'indice' => $colunaIdx, 'coluna' => $colunaIdx];
        $vazio = trim($valor) === '';
        if ($vazio && $nulidade === 'obrigatorio') {
            return $this->novoAchado($fonteId, is_string($snapshot) ? $snapshot : null, $manifesto, 'CAMPO_OBRIGATORIO_AUSENTE', 'erro', 'preenchimento', [$localizador], [$tipo], ['campo obrigatório ausente'], 'alta');
        }
        if ($vazio) {
            return null;
        }
        $invalido = match ($tipo) {
            'data' => preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($valor)) !== 1 || ! checkdate((int) substr(trim($valor), 5, 2), (int) substr(trim($valor), 8, 2), (int) substr(trim($valor), 0, 4)),
            'decimal' => preg_match('/^-?\d+([.,]\d+)?$/', trim($valor)) !== 1,
            'inteiro' => preg_match('/^-?\d+$/', trim($valor)) !== 1,
            'booleano' => ! in_array(strtoupper(trim($valor)), ['S', 'N', 'TRUE', 'FALSE', '1', '0', 'SIM', 'NAO'], true),
            default => false,
        };
        if ($invalido) {
            return $this->novoAchado($fonteId, is_string($snapshot) ? $snapshot : null, $manifesto, 'VALOR_INVALIDO', 'erro', $tipo === 'data' ? 'data' : 'valor', [$localizador], [$tipo], ['valor incompatível com o tipo mapeado'], 'alta');
        }

        return null;
    }

    /**
     * @param  list<string>|list<array<string, mixed>>  $localizadores
     * @param  list<string>  $atributos
     * @param  list<string>  $razoes
     * @return array<string, mixed>
     */
    private function novoAchado(string $fonteId, ?string $snapshot, array $manifesto, string $regraId, string $severidade, string $categoria, array $localizadores, array $atributos, array $razoes, string $confianca, string $estado = 'pendente'): array
    {
        $base = [
            'fonte_id' => $fonteId,
            'snapshot_sha256' => $snapshot,
            'localizadores_origem' => $localizadores,
            'mapa_versao' => (string) ($manifesto['mapa_versao'] ?? ''),
            'regras_versao' => (string) ($manifesto['regras_versao'] ?? ''),
            'parametros_hash' => (string) ($manifesto['parametros_hash'] ?? ''),
            'regra_id' => $regraId,
            'severidade' => $severidade,
            'categoria' => $categoria,
            'atributos_permitidos_comparados' => $atributos,
            'razoes' => array_map(static fn (string $r): string => Redator::texto($r), $razoes),
            'confianca_qualitativa' => $confianca,
            'estado' => $estado,
        ];
        $id = 'ACH-'.substr(hash('sha256', JsonCanonico::codificar($base)), 0, 20);
        $base['achado_id'] = $id;
        $base['pendencia_id'] = 'PEN-'.$id;

        return $base;
    }

    /**
     * @param  array<string, mixed>  $dialeto
     * @return list<list<string>>
     */
    private function linhasCsv(string $conteudo, array $dialeto): array
    {
        $delim = is_string($dialeto['delimitador'] ?? null) && $dialeto['delimitador'] !== '' ? $dialeto['delimitador'] : ',';
        $aspas = is_string($dialeto['aspas'] ?? null) && $dialeto['aspas'] !== '' ? $dialeto['aspas'] : '"';
        $linhas = [];
        foreach (preg_split('/\r\n|\r|\n/', $conteudo) ?: [] as $linha) {
            if ($linha === '') {
                continue;
            }
            $campos = [];
            $atual = '';
            $emAspas = false;
            $len = strlen($linha);
            for ($i = 0; $i < $len; $i++) {
                $c = $linha[$i];
                if ($c === $aspas) {
                    $emAspas = ! $emAspas;

                    continue;
                }
                if ($c === $delim && ! $emAspas) {
                    $campos[] = $atual;
                    $atual = '';

                    continue;
                }
                $atual .= $c;
            }
            $campos[] = $atual;
            $linhas[] = $campos;
        }

        return $linhas;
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
            'acao' => 'analisar',
            'resultado' => 'negado',
            'motivo_codigo' => $codigo,
        ]);
    }
}
