<?php

namespace App\Funcionalidades\Integracoes\Legado;

use App\Policies\DiagnosticoLegadoPolicy;
use Carbon\CarbonImmutable;
use JsonException;
use Throwable;

class InventarioLegado
{
    public function __construct(
        private readonly DiagnosticoLegadoPolicy $policy,
        private readonly LeitorSnapshot $leitor,
        private readonly RegistroDiagnostico $registro,
    ) {}

    /**
     * @param  list<string>  $fontesSelecionadas
     * @return array{manifesto_base: array<string, mixed>, artefatos: list<array{id: string, tipo: string, arquivo: string, conteudo: string, registros: int}>, fontes: int, itens: int, pendencias: int, inventario_completo: bool, estado: string, revalidacao: list<array{fonte_id: string, classe_acesso: string, acao: string, autorizacao_id: string, prova_hash: string}>, metadados_sha256: string, integridade_arquivos: array<string, array{presente: bool, sha256: string|null, bytes: int|null}>, arquivos_entrada: list<string>}
     */
    public function construir(
        string $entrada,
        string $caminhoAutorizacoes,
        string $operadorRef,
        string $execucaoId,
        string $pacoteId,
        array $fontesSelecionadas,
        TrilhaDiagnostico $trilha,
        string $dirAncora,
    ): array {
        $limites = (array) config('legado.limites', []);
        $agora = CarbonImmutable::now('UTC');
        $porFonte = [];
        /** @var array<string, array{fonte_id: string, classe_acesso: string, acao: string, autorizacao_id: string, prova_hash: string}> $revalidacao */
        $revalidacao = [];
        $autorizacaoRefs = [];
        $raizesProibidas = [$entrada];
        // E3-A: nenhuma leitura de dados ocorre antes da prova do inventário (metadados).
        $authMetadados = $this->policy->autorizar($operadorRef, 'catalogar', 'fontes.json', 'metadados', $caminhoAutorizacoes, $raizesProibidas, $agora);
        $autorizacaoRefs[$authMetadados['autorizacao_id']] = true;
        $revalidacao['fontes.json|metadados'] = [
            'fonte_id' => 'fontes.json', 'classe_acesso' => 'metadados', 'acao' => 'catalogar',
            'autorizacao_id' => $authMetadados['autorizacao_id'], 'prova_hash' => $authMetadados['prova_hash'],
        ];
        $trilha->registrar($operadorRef, 'autorizacao.verificada', 'cli', 'fontes.json', $execucaoId, 'Autorização institucional conferida para abrir o inventário.', 'confirmado', $agora);
        $metadados = $this->lerMetadados($entrada, $limites);
        $hashMetadados = $metadados['hash_original'];
        $authMetadadosVinculada = $this->policy->autorizar($operadorRef, 'catalogar', 'fontes.json', 'metadados', $caminhoAutorizacoes, $raizesProibidas, $agora, $hashMetadados);
        if ($authMetadadosVinculada['autorizacao_id'] !== $authMetadados['autorizacao_id']) {
            throw new AutorizacaoLegadoException('Autorização de inventário divergente.', 'AUTORIZACAO_ESCOPO');
        }
        $revalidacao['fontes.json|metadados']['prova_hash'] = $authMetadadosVinculada['prova_hash'];
        $fontes = $metadados['fontes'];
        $rotinas = $metadados['rotinas'];
        $todosArquivosDeclarados = $metadados['todos_arquivos'];

        if ($fontesSelecionadas !== []) {
            $ids = array_column($fontes, 'fonte_id');
            foreach ($fontesSelecionadas as $selecionada) {
                if (! in_array($selecionada, $ids, true)) {
                    throw new DiagnosticoLegadoException('Fonte selecionada não declarada no inventário.', 'FONTE_NAO_ENCONTRADA');
                }
            }
            $fontes = array_values(array_filter($fontes, static fn (array $f): bool => in_array($f['fonte_id'], $fontesSelecionadas, true)));
            $rotinas = array_values(array_filter($rotinas, static fn (array $r): bool => in_array((string) ($r['fonte_id'] ?? ''), $fontesSelecionadas, true)));
        }
        if ($fontes === []) {
            throw new DiagnosticoLegadoException('Nenhuma fonte declarada para catalogar.', 'INVENTARIO_VAZIO');
        }

        foreach ($fontes as $fonte) {
            $fonteId = (string) $fonte['fonte_id'];
            $classe = (string) $fonte['classe_acesso'];
            $auth = $this->policy->autorizar($operadorRef, 'catalogar', $fonteId, $classe, $caminhoAutorizacoes, $raizesProibidas, $agora, $hashMetadados);
            if (isset($fonte['autorizacao_ref']) && is_string($fonte['autorizacao_ref']) && $fonte['autorizacao_ref'] !== '' && $fonte['autorizacao_ref'] !== $auth['autorizacao_id']) {
                throw new AutorizacaoLegadoException('Referência de autorização divergente da prova verificada.', 'AUTORIZACAO_ESCOPO');
            }
            $autorizacaoRefs[$auth['autorizacao_id']] = true;
            $porFonte[$fonteId] = $auth;
            $revalidacao[$fonteId.'|'.$classe] = ['fonte_id' => $fonteId, 'classe_acesso' => $classe, 'acao' => 'catalogar', 'autorizacao_id' => $auth['autorizacao_id'], 'prova_hash' => $auth['prova_hash']];
            $trilha->registrar($operadorRef, 'autorizacao.verificada', 'cli', $fonteId, $execucaoId, 'Autorização institucional conferida para catalogar.', 'confirmado', $agora);
        }

        /** @var array<int, array{auth: array<string, mixed>, classe: string, fonte: array<string, mixed>}> $preAuthRotinas */
        $preAuthRotinas = [];
        foreach ($rotinas as $indiceRotina => $rotina) {
            if (! is_array($rotina)) {
                throw new DiagnosticoLegadoException('Rotina declarada em formato inválido.', 'METADADOS_INVALIDOS');
            }
            $rotinaIdPre = $rotina['rotina_id'] ?? null;
            $fonteIdPre = $rotina['fonte_id'] ?? null;
            if (! is_string($rotinaIdPre) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $rotinaIdPre) !== 1 || preg_match('/[A-Za-z]/', $rotinaIdPre) !== 1 || Redator::texto($rotinaIdPre) !== $rotinaIdPre || ! is_string($fonteIdPre)) {
                throw new DiagnosticoLegadoException('Rotina sem identificação válida.', 'METADADOS_INVALIDOS');
            }
            if (! isset($porFonte[$fonteIdPre])) {
                continue;
            }
            $fontePre = null;
            foreach ($fontes as $f) {
                if ($f['fonte_id'] === $fonteIdPre) {
                    $fontePre = $f;
                    break;
                }
            }
            if (! is_array($fontePre)) {
                throw new DiagnosticoLegadoException('Rotina referencia fonte não declarada.', 'METADADOS_INVALIDOS');
            }
            $classePre = is_string($rotina['classe_acesso'] ?? null) ? $rotina['classe_acesso'] : (string) $fontePre['classe_acesso'];
            $authPre = $this->policy->autorizar($operadorRef, 'catalogar', $fonteIdPre, $classePre, $caminhoAutorizacoes, $raizesProibidas, $agora, $hashMetadados);
            if (isset($rotina['autorizacao_ref']) && is_string($rotina['autorizacao_ref']) && $rotina['autorizacao_ref'] !== '' && $rotina['autorizacao_ref'] !== $authPre['autorizacao_id']) {
                throw new AutorizacaoLegadoException('Referência de autorização da rotina divergente.', 'AUTORIZACAO_ESCOPO');
            }
            $autorizacaoRefs[$authPre['autorizacao_id']] = true;
            $revalidacao[$fonteIdPre.'|'.$classePre] = ['fonte_id' => $fonteIdPre, 'classe_acesso' => $classePre, 'acao' => 'catalogar', 'autorizacao_id' => $authPre['autorizacao_id'], 'prova_hash' => $authPre['prova_hash']];
            $preAuthRotinas[$indiceRotina] = ['auth' => $authPre, 'classe' => $classePre, 'fonte' => $fontePre];
        }

        $integridadeArquivos = [];
        $itens = [];
        $pendencias = [];
        $contagens = [];
        $snapshotMetadados = $metadados['hash_original'];

        $addPendencia = function (string $fonteId, array $itensRef, string $codigo, string $motivo, string $escopo, ?string $evidenciaRef = null) use (&$pendencias): string {
            $chave = JsonCanonico::codificar([$fonteId, $itensRef, $codigo, $motivo, $escopo]);
            $id = 'PEN-'.substr(hash('sha256', $chave), 0, 16);
            if (! isset($pendencias[$id])) {
                $pendencias[$id] = [
                    'pendencia_id' => $id,
                    'codigo' => $codigo,
                    'item_refs' => array_values($itensRef),
                    'motivo' => Redator::texto($motivo),
                    'escopo_bloqueado' => $escopo,
                    'estado' => 'aberta',
                    'evidencia_ref' => $evidenciaRef,
                ];
            }

            return $id;
        };

        $normalizarData = function (mixed $valor, string $fonteId, array $itemRefs, string $campo, string $escopo) use ($addPendencia): ?string {
            if ($valor === null) {
                return null;
            }
            if (! is_string($valor) || trim($valor) === '') {
                $addPendencia($fonteId, $itemRefs, 'DATA_INVALIDA', "Data inválida em {$campo}.", $escopo);

                return null;
            }
            try {
                return CarbonImmutable::parse($valor)->utc()->format('Y-m-d\TH:i:s\Z');
            } catch (Throwable) {
                $addPendencia($fonteId, $itemRefs, 'DATA_INVALIDA', "Data inválida em {$campo}.", $escopo);

                return null;
            }
        };

        $avaliarAtividade = function (mixed $atividade, string $fonteId, array $itemRefs, string $escopo, ?string $responsavelPadrao = null) use ($addPendencia, $normalizarData): array {
            $permitidos = ['confirmada_ativa', 'confirmada_inativa', 'desconhecida', 'descontinuacao_proposta', 'descontinuacao_aceita'];
            $atividade = is_array($atividade) ? $atividade : [];
            $estado = $atividade['estado'] ?? null;
            if (! is_string($estado) || ! in_array($estado, $permitidos, true)) {
                $estado = 'desconhecida';
                $addPendencia($fonteId, $itemRefs, 'ATIVIDADE_INVALIDA', 'Classificação de atividade ausente ou inválida.', $escopo);
            }
            $conferido = $normalizarData($atividade['conferido_em'] ?? null, $fonteId, $itemRefs, 'conferido_em', $escopo);
            $evidencia = is_string($atividade['evidencia_ref'] ?? null) && trim($atividade['evidencia_ref']) !== '' ? Redator::texto($atividade['evidencia_ref']) : null;
            $responsavel = is_string($atividade['responsavel_ref'] ?? null) && trim($atividade['responsavel_ref']) !== '' ? Redator::texto($atividade['responsavel_ref']) : ($responsavelPadrao !== null ? Redator::texto($responsavelPadrao) : null);
            if ($estado === 'desconhecida') {
                $addPendencia($fonteId, $itemRefs, 'ATIVIDADE_DESCONHECIDA', 'Atividade desconhecida exige investigação e classificação humana.', $escopo, $evidencia);
            } elseif ($estado !== 'desconhecida') {
                if ($conferido === null || $evidencia === null || $responsavel === null) {
                    $addPendencia($fonteId, $itemRefs, 'ATIVIDADE_SEM_EVIDENCIA', 'Atividade declarada sem evidência, conferência ou responsável completos.', $escopo, $evidencia);
                    if (str_starts_with($estado, 'confirmada_')) {
                        $estado = 'desconhecida';
                    }
                }
            }

            return [
                'atividade' => $estado,
                'conferido_em' => $conferido,
                'evidencia_ref' => $evidencia,
                'responsavel_ref' => $responsavel,
            ];
        };

        $arquivosDeclarados = [];
        $itensPorFonte = [];
        $contagemInicial = [];

        foreach ($fontes as $fonte) {
            $fonteId = (string) $fonte['fonte_id'];
            $classe = (string) $fonte['classe_acesso'];
            $tipoFonte = (string) ($fonte['tipo'] ?? 'arquivo');
            $auth = $porFonte[$fonteId];
            $contagemInicial[$fonteId] = ['linhas_lidas' => 0, 'linhas_analisadas' => 0, 'linhas_com_erro' => 0, 'linhas_nao_analisadas' => 0];
            $this->validarFonteEstrutura($fonte);

            $origemRef = Redator::texto((string) ($fonte['origem_ref'] ?? ''));
            $versaoOrigem = Redator::texto((string) ($fonte['versao_origem'] ?? 'desconhecida'));
            $responsavel = Redator::texto((string) ($fonte['responsavel_ref'] ?? ''));
            $exportado = $normalizarData($fonte['exportado_em'] ?? null, $fonteId, [$fonteId.':fonte'], 'exportado_em', $fonteId);
            if (($fonte['exportado_em'] ?? null) === null) {
                $addPendencia($fonteId, [$fonteId.':fonte'], 'EXPORTADO_EM_DESCONHECIDO', 'Data de exportação desconhecida.', $fonteId);
            }
            if ($responsavel === '') {
                $addPendencia($fonteId, [$fonteId.':fonte'], 'RESPONSAVEL_AUSENTE', 'Responsável pela fonte não declarado.', $fonteId);
            }
            $atividadeFonte = $avaliarAtividade($fonte['atividade'] ?? null, $fonteId, [$fonteId.':fonte'], $fonteId, $responsavel === '' ? null : $responsavel);
            $snapshotFonte = $snapshotMetadados;
            $fonteItem = [
                'fonte_id' => $fonteId,
                'item_id' => $fonteId.':fonte',
                'tipo' => 'fonte',
                'tipo_fonte' => $tipoFonte,
                'classe_acesso' => $classe,
                'origem_ref' => $origemRef,
                'snapshot_id' => 'snap-'.substr($snapshotFonte, 0, 16),
                'snapshot_sha256' => $snapshotFonte,
                'versao_origem' => $versaoOrigem,
                'exportado_em' => $exportado,
                'formato' => 'metadados',
                'encoding' => 'UTF-8',
                'dialeto_csv' => null,
                'localizador' => 'fonte',
                'atividade' => $atividadeFonte['atividade'],
                'conferido_em' => $atividadeFonte['conferido_em'],
                'evidencia_ref' => $atividadeFonte['evidencia_ref'],
                'responsavel_ref' => $atividadeFonte['responsavel_ref'] ?? $responsavel,
                'autorizacao_ref' => $auth['autorizacao_id'],
            ];
            $itens[$fonteItem['item_id']] = $fonteItem;
            $itensPorFonte[$fonteId][] = $fonteItem['item_id'];

            if (! array_key_exists('arquivos', $fonte)) {
                $addPendencia($fonteId, [$fonteId.':fonte'], 'EXPORTACAO_NAO_DECLARADA', 'Fonte sem lista de arquivos de exportação declarada.', $fonteId);
            }
            $arquivos = $fonte['arquivos'] ?? null;
            if ($arquivos !== null && ! is_array($arquivos)) {
                throw new DiagnosticoLegadoException('Lista de arquivos da fonte inválida.', 'METADADOS_INVALIDOS');
            }
            if (is_array($arquivos) && $arquivos === []) {
                $addPendencia($fonteId, [$fonteId.':fonte'], 'EXPORTACAO_AUSENTE', 'Fonte sem arquivo de exportação declarado.', $fonteId);
            }
            if (is_array($arquivos) && count($arquivos) > (int) ($limites['arquivos'] ?? 64)) {
                throw new DiagnosticoLegadoException('Limite de arquivos declarados excedido.', 'LIMITE_ARQUIVOS_EXCEDIDO');
            }

            $snapshotArquivos = [];
            foreach ((is_array($arquivos) ? $arquivos : []) as $indiceArquivo => $arquivoMeta) {
                if (! is_array($arquivoMeta)) {
                    throw new DiagnosticoLegadoException('Metadados de arquivo inválidos.', 'METADADOS_INVALIDOS');
                }
                $relativo = $arquivoMeta['caminho_relativo'] ?? null;
                if (! is_string($relativo) || $relativo === '') {
                    $addPendencia($fonteId, [$fonteId.':arquivo:'.$indiceArquivo], 'EXPORTACAO_AUSENTE', 'Arquivo de exportação sem caminho relativo.', $fonteId);

                    continue;
                }
                if (isset($arquivosDeclarados[$relativo])) {
                    $addPendencia($fonteId, [$fonteId.':arquivo:'.$indiceArquivo], 'CAMINHO_DUPLICADO', 'Mesmo arquivo declarado mais de uma vez.', $fonteId);

                    continue;
                }
                $arquivosDeclarados[$relativo] = true;
                $itemArquivoId = $fonteId.':arquivo:'.$indiceArquivo;
                try {
                    $caminhoReal = GuardaCaminhos::resolverRelativoSeguro($entrada, $relativo, true);
                } catch (DiagnosticoLegadoException $e) {
                    if ($e->codigo() === 'ARQUIVO_AUSENTE') {
                        $integridadeArquivos[$relativo] = ['presente' => false, 'sha256' => null, 'bytes' => null];
                        $addPendencia($fonteId, [$itemArquivoId], 'EXPORTACAO_AUSENTE', 'Arquivo de exportação declarado ausente.', $fonteId);
                        $itens[$itemArquivoId] = array_merge($fonteItem, [
                            'item_id' => $itemArquivoId,
                            'tipo' => 'arquivo',
                            'snapshot_id' => null,
                            'snapshot_sha256' => null,
                            'formato' => Redator::texto((string) ($arquivoMeta['formato'] ?? 'desconhecido')),
                            'localizador' => Redator::texto($relativo),
                            'situacao' => 'ausente',
                        ]);
                        $itensPorFonte[$fonteId][] = $itemArquivoId;

                        continue;
                    }
                    throw $e;
                }

                $this->registro->registrarLeituraDuravel($dirAncora, $pacoteId, [
                    'ocorrido_em' => $agora->format('Y-m-d\TH:i:s\Z'),
                    'pacote_id' => $pacoteId,
                    'execucao_id' => $execucaoId,
                    'operador_ref' => $operadorRef,
                    'acao' => in_array($classe, ['kit', 'tesouraria', 'zoom'], true) ? 'leitura_sensivel' : 'leitura',
                    'classe_acesso' => $classe,
                    'entidade_ref' => $itemArquivoId,
                    'resultado' => 'iniciada',
                ]);
                $trilha->registrar(
                    $operadorRef,
                    in_array($classe, ['kit', 'tesouraria', 'zoom'], true) ? 'leitura_sensivel' : 'leitura',
                    'cli',
                    $itemArquivoId,
                    $execucaoId,
                    'Leitura de cópia autorizada para catálogo offline.',
                    'confirmado',
                    $agora,
                );
                $leitura = $this->leitor->lerArquivo($caminhoReal, $relativo, $arquivoMeta, $limites, $itemArquivoId);
                $integridadeArquivos[$relativo] = [
                    'presente' => true,
                    'sha256' => is_string($leitura['snapshot_sha256']) ? $leitura['snapshot_sha256'] : null,
                    'bytes' => is_int($leitura['bytes']) ? $leitura['bytes'] : null,
                ];
                $snapshotArquivo = is_string($leitura['snapshot_sha256']) ? $leitura['snapshot_sha256'] : $snapshotFonte;
                $snapshotArquivos[] = $snapshotArquivo;
                $contagemInicial[$fonteId]['linhas_lidas'] += (int) $leitura['linhas_lidas'];
                $contagemInicial[$fonteId]['linhas_analisadas'] += (int) $leitura['linhas_analisadas'];
                $contagemInicial[$fonteId]['linhas_com_erro'] += (int) $leitura['linhas_com_erro'];
                $contagemInicial[$fonteId]['linhas_nao_analisadas'] += (int) $leitura['linhas_nao_analisadas'];

                $itemArquivo = array_merge($fonteItem, [
                    'item_id' => $itemArquivoId,
                    'tipo' => 'arquivo',
                    'snapshot_id' => is_string($leitura['snapshot_sha256']) ? 'snap-'.substr((string) $leitura['snapshot_sha256'], 0, 16) : null,
                    'snapshot_sha256' => $leitura['snapshot_sha256'],
                    'formato' => $leitura['formato'],
                    'encoding' => $leitura['encoding'],
                    'dialeto_csv' => $leitura['dialeto_csv'],
                    'localizador' => Redator::texto($relativo),
                    'situacao' => $leitura['status'],
                    'bytes' => $leitura['bytes'],
                    'cobertura' => $leitura['cobertura'],
                    'truncado' => $leitura['truncado'],
                ]);
                $itens[$itemArquivoId] = $itemArquivo;
                $itensPorFonte[$fonteId][] = $itemArquivoId;

                foreach ((array) $leitura['erros'] as $erro) {
                    if (! is_array($erro)) {
                        continue;
                    }
                    $codigo = (string) ($erro['codigo'] ?? 'LEITURA_PARCIAL');
                    $linha = isset($erro['linha']) ? (string) $erro['linha'] : '';
                    $motivo = $linha !== '' ? "Leitura parcial em linha {$linha}: {$codigo}." : "Leitura parcial: {$codigo}.";
                    $addPendencia($fonteId, [$itemArquivoId], $codigo, $motivo, $fonteId);
                }

                if (in_array($tipoFonte, ['sheets'], true) || isset($arquivoMeta['aba'])) {
                    $aba = is_string($arquivoMeta['aba'] ?? null) && trim($arquivoMeta['aba']) !== '' ? Redator::texto($arquivoMeta['aba']) : 'arquivo:'.$indiceArquivo;
                    $itemAbaId = $fonteId.':aba:'.$indiceArquivo;
                    $itemAba = array_merge($itemArquivo, [
                        'item_id' => $itemAbaId,
                        'tipo' => 'aba',
                        'localizador' => $aba,
                    ]);
                    $itens[$itemAbaId] = $itemAba;
                    $itensPorFonte[$fonteId][] = $itemAbaId;
                    foreach ((array) $leitura['colunas'] as $coluna) {
                        if (! is_array($coluna)) {
                            continue;
                        }
                        $colIdx = (int) ($coluna['indice'] ?? 0);
                        $colNome = Redator::texto((string) ($coluna['nome'] ?? ''));
                        $itemColId = $fonteId.':coluna:'.$indiceArquivo.':'.$colIdx;
                        $itens[$itemColId] = array_merge($itemArquivo, [
                            'item_id' => $itemColId,
                            'tipo' => 'coluna',
                            'localizador' => $aba.'#'.$colIdx,
                            'aba' => $aba,
                            'coluna_indice' => $colIdx,
                            'coluna_nome' => $colNome,
                        ]);
                        $itensPorFonte[$fonteId][] = $itemColId;
                    }
                } else {
                    foreach ((array) $leitura['colunas'] as $coluna) {
                        if (! is_array($coluna)) {
                            continue;
                        }
                        $colIdx = (int) ($coluna['indice'] ?? 0);
                        $colNome = Redator::texto((string) ($coluna['nome'] ?? ''));
                        $itemColId = $fonteId.':coluna:'.$indiceArquivo.':'.$colIdx;
                        $itens[$itemColId] = array_merge($itemArquivo, [
                            'item_id' => $itemColId,
                            'tipo' => 'coluna',
                            'localizador' => 'arquivo:'.$indiceArquivo.'#'.$colIdx,
                            'coluna_indice' => $colIdx,
                            'coluna_nome' => $colNome,
                        ]);
                        $itensPorFonte[$fonteId][] = $itemColId;
                    }
                }

                foreach ((array) $leitura['formulas'] as $formulaCelula) {
                    if (! is_array($formulaCelula)) {
                        continue;
                    }
                    $formulaRef = 'formula_celula:'.$indiceArquivo.':'.substr(hash('sha256', JsonCanonico::codificar($formulaCelula)), 0, 16);
                    $itemFormulaId = $fonteId.':'.$formulaRef;
                    $itens[$itemFormulaId] = array_merge($itemArquivo, [
                        'item_id' => $itemFormulaId,
                        'tipo' => 'formula',
                        'localizador' => Redator::texto((string) ($formulaCelula['localizador'] ?? 'celula')),
                        'expressao_redigida' => Redator::texto((string) ($formulaCelula['expressao'] ?? '')),
                        'criterio_comparacao' => null,
                        'origem_formula' => 'celula_csv',
                    ]);
                    $itensPorFonte[$fonteId][] = $itemFormulaId;
                    $addPendencia($fonteId, [$itemFormulaId], 'FORMULA_SEM_CRITERIO_COMPARACAO', 'Fórmula de célula sem regra de cálculo e caso de comparação declarados.', $fonteId);
                }
            }

            if ($snapshotArquivos !== []) {
                $snapshotFonte = hash('sha256', implode(':', $snapshotArquivos));
                $itens[$fonteId.':fonte']['snapshot_sha256'] = $snapshotFonte;
                $itens[$fonteId.':fonte']['snapshot_id'] = 'snap-'.substr($snapshotFonte, 0, 16);
            }

            foreach ((array) ($fonte['formulas'] ?? []) as $indiceFormula => $formula) {
                if (! is_array($formula)) {
                    $addPendencia($fonteId, [$fonteId.':formula:'.$indiceFormula], 'FORMULA_INVALIDA', 'Fórmula declarada em formato inválido.', $fonteId);

                    continue;
                }
                $itemFormulaId = $fonteId.':formula:'.$indiceFormula;
                $expressao = is_string($formula['expressao'] ?? null) ? Redator::texto($formula['expressao']) : null;
                $criterio = is_string($formula['criterio_comparacao'] ?? null) ? Redator::texto($formula['criterio_comparacao']) : (is_string($formula['caso_comparacao'] ?? null) ? Redator::texto($formula['caso_comparacao']) : null);
                if ($expressao === null || $criterio === null || $criterio === '') {
                    $addPendencia($fonteId, [$itemFormulaId], 'FORMULA_INCOMPLETA', 'Fórmula sem expressão ou caso de comparação declarados.', $fonteId);
                }
                $itens[$itemFormulaId] = array_merge($fonteItem, [
                    'item_id' => $itemFormulaId,
                    'tipo' => 'formula',
                    'localizador' => Redator::texto((string) ($formula['localizador'] ?? ('formula:'.$indiceFormula))),
                    'expressao_redigida' => $expressao,
                    'criterio_comparacao' => $criterio,
                    'origem_formula' => 'metadados',
                    'relacionamentos_refs' => array_values(array_map(static fn (mixed $v): string => Redator::texto((string) $v), is_array($formula['relacionamentos'] ?? null) ? $formula['relacionamentos'] : [])),
                ]);
                $itensPorFonte[$fonteId][] = $itemFormulaId;
            }

            foreach ((array) ($fonte['relacionamentos'] ?? []) as $indiceRel => $relacao) {
                $itemRelId = $fonteId.':relacao:'.$indiceRel;
                $rel = is_array($relacao) ? $relacao : [];
                $origemRel = is_string($rel['origem'] ?? null) ? Redator::texto($rel['origem']) : null;
                $destinoRel = is_string($rel['destino'] ?? null) ? Redator::texto($rel['destino']) : null;
                $descricaoRel = is_string($rel['descricao'] ?? null) ? Redator::texto($rel['descricao']) : null;
                if ($origemRel === null || $destinoRel === null) {
                    $addPendencia($fonteId, [$itemRelId], 'RELACIONAMENTO_INCOMPLETO', 'Relacionamento sem origem ou destino declarados.', $fonteId);
                }
                $itens[$itemRelId] = array_merge($fonteItem, [
                    'item_id' => $itemRelId,
                    'tipo' => 'relacionamento',
                    'localizador' => Redator::texto((string) ($rel['localizador'] ?? ('relacao:'.$indiceRel))),
                    'origem_relacionada' => $origemRel,
                    'destino_relacionado' => $destinoRel,
                    'descricao_relacionamento' => $descricaoRel,
                ]);
                $itensPorFonte[$fonteId][] = $itemRelId;
            }

            $contagens[$fonteId] = array_merge($contagemInicial[$fonteId], [
                'fonte_id' => $fonteId,
                'classe_acesso' => $classe,
                'achados' => 0,
                'decisoes' => 0,
                'pendencias' => 0,
                'cobertura' => 'completa',
            ]);
        }

        foreach ($rotinas as $indiceRotina => $rotina) {
            $rotinaId = $rotina['rotina_id'] ?? null;
            $fonteId = $rotina['fonte_id'] ?? null;
            if (! is_string($rotinaId) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $rotinaId) !== 1 || ! is_string($fonteId)) {
                throw new DiagnosticoLegadoException('Rotina sem identificação válida.', 'METADADOS_INVALIDOS');
            }
            if (! isset($porFonte[$fonteId])) {
                $escopo = 'rotina:'.$rotinaId;
                $addPendencia('__orfao__', [$escopo], 'ROTINA_FONTE_NAO_DECLARADA', 'Rotina referencia fonte não declarada.', $escopo);
                $itens['orfao:rotina:'.$indiceRotina] = [
                    'fonte_id' => 'nao_declarada',
                    'item_id' => 'orfao:rotina:'.$indiceRotina,
                    'tipo' => 'rotina',
                    'rotina_id' => $rotinaId,
                    'classe_acesso' => 'desconhecida',
                    'origem_ref' => Redator::texto((string) ($rotina['origem_ref'] ?? '')),
                    'snapshot_id' => 'snap-'.substr($snapshotMetadados, 0, 16),
                    'snapshot_sha256' => $snapshotMetadados,
                    'versao_origem' => 'desconhecida',
                    'exportado_em' => null,
                    'formato' => 'rotina',
                    'encoding' => 'UTF-8',
                    'dialeto_csv' => null,
                    'localizador' => 'rotina:'.$rotinaId,
                    'atividade' => 'desconhecida',
                    'conferido_em' => null,
                    'evidencia_ref' => null,
                    'responsavel_ref' => null,
                    'autorizacao_ref' => null,
                ];

                continue;
            }
            if (! isset($preAuthRotinas[$indiceRotina])) {
                throw new AutorizacaoLegadoException('Rotina sem autorização prévia.', 'AUTORIZACAO_AUSENTE');
            }
            $pre = $preAuthRotinas[$indiceRotina];
            $fonte = $pre['fonte'];
            $classeRotina = $pre['classe'];
            $authRotina = $pre['auth'];
            $itemRotinaId = $fonteId.':rotina:'.$rotinaId;
            $gatilho = is_string($rotina['gatilho'] ?? null) && trim($rotina['gatilho']) !== '' ? Redator::texto($rotina['gatilho']) : null;
            $entradas = $rotina['entradas_schema'] ?? null;
            $entradasValidas = is_array($entradas) && $entradas !== [];
            $destinosValidos = is_array($rotina['saidas_destinos_refs'] ?? null) && array_is_list($rotina['saidas_destinos_refs']) && $rotina['saidas_destinos_refs'] !== [] && count(array_filter($rotina['saidas_destinos_refs'], 'is_string')) === count($rotina['saidas_destinos_refs']);
            $dependenciasValidas = is_array($rotina['dependencias_refs'] ?? null) && array_is_list($rotina['dependencias_refs']) && count(array_filter($rotina['dependencias_refs'], 'is_string')) === count($rotina['dependencias_refs']);
            $credenciaisValidas = is_array($rotina['credencial_refs'] ?? null) && array_is_list($rotina['credencial_refs']) && count(array_filter($rotina['credencial_refs'], 'is_string')) === count($rotina['credencial_refs']);
            $eq = is_string($rotina['criterio_equivalencia'] ?? null) && trim($rotina['criterio_equivalencia']) !== '' ? Redator::texto($rotina['criterio_equivalencia']) : null;
            $aceite = is_string($rotina['criterio_aceite'] ?? null) && trim($rotina['criterio_aceite']) !== '' ? Redator::texto($rotina['criterio_aceite']) : null;
            if ($gatilho === null) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_AUSENTE', 'Rotina sem campo obrigatório: gatilho.', $fonteId);
            }
            if (! $entradasValidas) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_INVALIDO', 'Rotina sem campo obrigatório válido: entradas_schema.', $fonteId);
            }
            if (! $destinosValidos) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_INVALIDO', 'Rotina sem campo obrigatório válido: saidas_destinos_refs.', $fonteId);
            }
            if (! $dependenciasValidas) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_INVALIDO', 'Rotina sem campo obrigatório válido: dependencias_refs.', $fonteId);
            }
            if (! $credenciaisValidas) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_INVALIDO', 'Rotina sem campo obrigatório válido: credencial_refs.', $fonteId);
            }
            if ($eq === null) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_AUSENTE', 'Rotina sem campo obrigatório: criterio_equivalencia.', $fonteId);
            }
            if ($aceite === null) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_AUSENTE', 'Rotina sem campo obrigatório: criterio_aceite.', $fonteId);
            }
            $responsavelRotina = is_string($rotina['responsavel_ref'] ?? null) && trim($rotina['responsavel_ref']) !== '' ? Redator::texto($rotina['responsavel_ref']) : (is_string($fonte['responsavel_ref'] ?? null) ? Redator::texto($fonte['responsavel_ref']) : null);
            if ($responsavelRotina === null) {
                $addPendencia($fonteId, [$itemRotinaId], 'ROTINA_CAMPO_AUSENTE', 'Rotina sem responsável declarado.', $fonteId);
            }
            $atividadeRotina = $avaliarAtividade($rotina['atividade'] ?? null, $fonteId, [$itemRotinaId], $fonteId, $responsavelRotina);
            $exportadoRotina = $normalizarData($rotina['exportado_em'] ?? ($fonte['exportado_em'] ?? null), $fonteId, [$itemRotinaId], 'exportado_em', $fonteId);
            $itens[$itemRotinaId] = [
                'fonte_id' => $fonteId,
                'item_id' => $itemRotinaId,
                'tipo' => 'rotina',
                'rotina_id' => $rotinaId,
                'classe_acesso' => $classeRotina,
                'origem_ref' => Redator::texto((string) ($rotina['origem_ref'] ?? $fonte['origem_ref'] ?? '')),
                'snapshot_id' => 'snap-'.substr($snapshotMetadados, 0, 16),
                'snapshot_sha256' => $snapshotMetadados,
                'versao_origem' => Redator::texto((string) ($rotina['versao_origem'] ?? $fonte['versao_origem'] ?? 'desconhecida')),
                'exportado_em' => $exportadoRotina,
                'formato' => 'rotina',
                'encoding' => 'UTF-8',
                'dialeto_csv' => null,
                'localizador' => 'rotina:'.$rotinaId,
                'atividade' => $atividadeRotina['atividade'],
                'conferido_em' => $atividadeRotina['conferido_em'],
                'evidencia_ref' => $atividadeRotina['evidencia_ref'],
                'responsavel_ref' => $atividadeRotina['responsavel_ref'] ?? $responsavelRotina,
                'autorizacao_ref' => $authRotina['autorizacao_id'],
                'gatilho' => $gatilho,
                'entradas_schema' => $entradasValidas ? Redator::valor($entradas) : null,
                'saidas_destinos_refs' => $destinosValidos ? array_map(static fn (mixed $v): string => Redator::texto((string) $v), $rotina['saidas_destinos_refs']) : [],
                'dependencias_refs' => $dependenciasValidas ? array_map(static fn (mixed $v): string => Redator::texto((string) $v), $rotina['dependencias_refs']) : [],
                'credencial_refs' => $credenciaisValidas ? array_map(static fn (mixed $v): string => Redator::texto((string) $v), $rotina['credencial_refs']) : [],
                'criterio_equivalencia' => $eq,
                'criterio_aceite' => $aceite,
            ];
            $itensPorFonte[$fonteId][] = $itemRotinaId;
        }

        $arquivosEntrada = GuardaCaminhos::listarArquivos($entrada, (int) ($limites['arquivos'] ?? 64));
        foreach ($arquivosEntrada as $relativo) {
            if ($relativo === 'fontes.json') {
                continue;
            }
            if (! isset($arquivosDeclarados[$relativo]) && ! isset($todosArquivosDeclarados[$relativo])) {
                $ref = 'arquivo_nao_declarado:'.substr(hash('sha256', $relativo), 0, 16);
                $addPendencia('__nao_declarado__', [$ref], 'ARQUIVO_NAO_DECLARADO', 'Arquivo presente na cópia de entrada não declarado no inventário.', 'inventario');
            }
        }

        foreach ($contagens as $fonteId => &$contagem) {
            $temPendencia = false;
            $qtdPendencias = 0;
            foreach ($pendencias as $pendencia) {
                $pertence = $pendencia['escopo_bloqueado'] === $fonteId;
                if (! $pertence) {
                    foreach ((array) $pendencia['item_refs'] as $ref) {
                        if (is_string($ref) && str_starts_with($ref, $fonteId.':')) {
                            $pertence = true;
                            break;
                        }
                    }
                }
                if ($pertence) {
                    $qtdPendencias++;
                    $temPendencia = true;
                }
            }
            $contagem['pendencias'] = $qtdPendencias;
            $contagem['cobertura'] = $temPendencia ? 'parcial' : 'completa';
            if ($contagem['linhas_lidas'] !== $contagem['linhas_analisadas'] + $contagem['linhas_nao_analisadas'] || $contagem['linhas_com_erro'] > $contagem['linhas_nao_analisadas']) {
                $contagem['linhas_nao_analisadas'] = max(0, $contagem['linhas_lidas'] - $contagem['linhas_analisadas']);
                $contagem['linhas_com_erro'] = min($contagem['linhas_com_erro'], $contagem['linhas_nao_analisadas']);
            }
        }
        unset($contagem);

        ksort($itens);
        ksort($pendencias);
        $itensLista = array_values($itens);
        $pendenciasLista = array_values($pendencias);
        $contagensLista = array_values($contagens);
        usort($contagensLista, static fn (array $a, array $b): int => strcmp((string) $a['fonte_id'], (string) $b['fonte_id']));

        $inventarioConteudo = $this->jsonl($itensLista);
        $pendenciasConteudo = $this->jsonl($pendenciasLista);
        $resumoConteudo = $this->resumoCsv($pacoteId, $contagensLista);
        $inventarioCompleto = $pendenciasLista === [];
        $estado = 'parcial';

        $manifestoBase = [
            'schema_version' => (string) config('legado.schema_version', '1.0.0'),
            'pacote_id' => $pacoteId,
            'execucao_id' => $execucaoId,
            'operador_ref' => $operadorRef,
            'autorizacao_refs' => array_keys($autorizacaoRefs),
            'inventario_versao' => '1.0.0',
            'inventario_completo' => $inventarioCompleto,
            'mapa_versao' => null,
            'regras_versao' => null,
            'parametros_hash' => JsonCanonico::hash([
                'schema_version' => (string) config('legado.schema_version', '1.0.0'),
                'limites' => config('legado.limites'),
                'formatos' => config('legado.formatos'),
                'classes' => config('legado.classes'),
                'finalidade' => config('legado.finalidade'),
            ]),
            'estado' => $estado,
            'pendencias_ids' => array_map(static fn (array $p): string => (string) $p['pendencia_id'], $pendenciasLista),
            'contagens_por_fonte' => $contagensLista,
        ];

        $artefatos = [
            ['id' => 'inventario', 'tipo' => 'jsonl', 'arquivo' => 'inventario.jsonl', 'conteudo' => $inventarioConteudo, 'registros' => count($itensLista)],
            ['id' => 'pendencias', 'tipo' => 'jsonl', 'arquivo' => 'pendencias.jsonl', 'conteudo' => $pendenciasConteudo, 'registros' => count($pendenciasLista)],
            ['id' => 'resumo', 'tipo' => 'csv_resumo', 'arquivo' => 'resumo.csv', 'conteudo' => $resumoConteudo, 'registros' => count($contagensLista)],
        ];

        return [
            'manifesto_base' => $manifestoBase,
            'artefatos' => $artefatos,
            'fontes' => count($fontes),
            'itens' => count($itensLista),
            'pendencias' => count($pendenciasLista),
            'inventario_completo' => $inventarioCompleto,
            'estado' => $estado,
            'revalidacao' => array_values($revalidacao),
            'metadados_sha256' => $metadados['hash_original'],
            'integridade_arquivos' => $integridadeArquivos,
            'arquivos_entrada' => $arquivosEntrada,
        ];
    }

    /**
     * @param  array<string, int>  $limites
     * @return array{fontes: list<array<string, mixed>>, rotinas: list<mixed>, hash_original: string, todos_arquivos: array<string, bool>}
     */
    private function lerMetadados(string $entrada, array $limites): array
    {
        $caminho = GuardaCaminhos::resolverRelativoSeguro($entrada, 'fontes.json', true);
        try {
            $leitura = GuardaCaminhos::lerArquivoEstavel($caminho, (int) ($limites['bytes_arquivo'] ?? 0));
        } catch (DiagnosticoLegadoException $e) {
            throw new DiagnosticoLegadoException('Inventário de fontes recusado: '.$e->getMessage(), $e->codigo());
        }
        $conteudo = $leitura['conteudo'];
        if (str_contains($conteudo, "\0") || ! mb_check_encoding($conteudo, 'UTF-8')) {
            throw new DiagnosticoLegadoException('Inventário de fontes inválido.', 'METADADOS_INVALIDOS');
        }
        if (str_starts_with($conteudo, "\xEF\xBB\xBF")) {
            $conteudo = substr($conteudo, 3);
        }
        try {
            $dados = json_decode($conteudo, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DiagnosticoLegadoException('Inventário de fontes inválido.', 'METADADOS_INVALIDOS');
        }
        if (! is_array($dados) || ! is_array($dados['fontes'] ?? null) || ! array_is_list($dados['fontes'])) {
            throw new DiagnosticoLegadoException('Inventário de fontes inválido.', 'METADADOS_INVALIDOS');
        }
        $fontes = $dados['fontes'];
        $rotinas = $dados['rotinas'] ?? [];
        if (! is_array($rotinas) || ! array_is_list($rotinas)) {
            throw new DiagnosticoLegadoException('Rotinas do inventário inválidas.', 'METADADOS_INVALIDOS');
        }
        $vistos = [];
        $todosArquivos = [];
        foreach ($fontes as $fonte) {
            if (! is_array($fonte)) {
                throw new DiagnosticoLegadoException('Fonte do inventário inválida.', 'METADADOS_INVALIDOS');
            }
            $fonteId = $fonte['fonte_id'] ?? null;
            if (! is_string($fonteId) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $fonteId) !== 1 || preg_match('/[A-Za-z]/', $fonteId) !== 1 || Redator::texto($fonteId) !== $fonteId || isset($vistos[$fonteId])) {
                throw new DiagnosticoLegadoException('Identificação de fonte inválida ou duplicada.', 'METADADOS_INVALIDOS');
            }
            if (! is_string($fonte['classe_acesso'] ?? null) || $fonte['classe_acesso'] === '') {
                throw new DiagnosticoLegadoException('Classe de acesso da fonte não declarada.', 'METADADOS_INVALIDOS');
            }
            $vistos[$fonteId] = true;
            foreach ((array) ($fonte['arquivos'] ?? []) as $arq) {
                if (is_array($arq) && is_string($arq['caminho_relativo'] ?? null) && $arq['caminho_relativo'] !== '') {
                    $todosArquivos[$arq['caminho_relativo']] = true;
                }
            }
        }

        return ['fontes' => $fontes, 'rotinas' => $rotinas, 'hash_original' => $leitura['sha256'], 'todos_arquivos' => $todosArquivos];
    }

    /**
     * @param  array<string, mixed>  $fonte
     */
    private function validarFonteEstrutura(array $fonte): void
    {
        if (! is_string($fonte['tipo'] ?? null) || trim($fonte['tipo']) === '') {
            throw new DiagnosticoLegadoException('Tipo da fonte não declarado.', 'METADADOS_INVALIDOS');
        }
        if (! is_string($fonte['origem_ref'] ?? null) || trim($fonte['origem_ref']) === '') {
            throw new DiagnosticoLegadoException('Origem da fonte não declarada.', 'METADADOS_INVALIDOS');
        }
        if (! is_string($fonte['versao_origem'] ?? null) || trim($fonte['versao_origem']) === '') {
            throw new DiagnosticoLegadoException('Versão de origem da fonte não declarada.', 'METADADOS_INVALIDOS');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     */
    private function jsonl(array $registros): string
    {
        $linhas = '';
        foreach ($registros as $registro) {
            $linhas .= JsonCanonico::codificar($registro)."\n";
        }

        return $linhas;
    }

    /**
     * @param  list<array<string, mixed>>  $contagens
     */
    private function resumoCsv(string $pacoteId, array $contagens): string
    {
        $colunas = ['pacote_id', 'fonte_id', 'classe_acesso', 'estado', 'linhas_lidas', 'linhas_analisadas', 'linhas_com_erro', 'linhas_nao_analisadas', 'achados', 'decisoes', 'pendencias', 'cobertura'];
        $linhas = [implode(',', $colunas)];
        foreach ($contagens as $contagem) {
            $valores = [
                $pacoteId,
                (string) $contagem['fonte_id'],
                (string) ($contagem['classe_acesso'] ?? ''),
                'parcial',
                (string) $contagem['linhas_lidas'],
                (string) $contagem['linhas_analisadas'],
                (string) $contagem['linhas_com_erro'],
                (string) $contagem['linhas_nao_analisadas'],
                (string) $contagem['achados'],
                (string) $contagem['decisoes'],
                (string) $contagem['pendencias'],
                (string) $contagem['cobertura'],
            ];
            $linhas[] = implode(',', array_map([$this, 'celulaCsv'], $valores));
        }

        return implode("\n", $linhas)."\n";
    }

    private function celulaCsv(mixed $valor): string
    {
        $texto = Redator::texto((string) $valor);
        if (preg_match('/^[\s]*[=+\-@\t\r]/', $texto) === 1) {
            $texto = "'".$texto;
        }
        if (str_contains($texto, ',') || str_contains($texto, '"') || str_contains($texto, "\n") || str_contains($texto, "\r")) {
            return '"'.str_replace('"', '""', $texto).'"';
        }

        return $texto;
    }
}
