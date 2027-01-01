<?php

namespace App\Funcionalidades\Integracoes\Legado;

use App\Policies\DiagnosticoLegadoPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class MapaLegado
{
    public function __construct(
        private readonly DiagnosticoLegadoPolicy $policy,
        private readonly RegistroDiagnostico $registro,
        private readonly TransformacaoDeclarativa $transformacao,
    ) {}

    /**
     * @return array{mapa_versao: string, revisao: int, itens_mapeados: int, pendencias_mapa: int, mapa_completo: bool, estado: string}
     */
    public function executar(
        string $saida,
        string $ancora,
        string $pacoteId,
        string $autorizacoes,
        string $operador,
        string $mapaArquivo,
        int $revisaoEsperada,
        string $motivo,
    ): array {
        if (config('legado.producao_habilitada', false) !== true) {
            throw new DiagnosticoLegadoException('Gates E3-A/F/P/T abertos: mapeamento real bloqueado; use ensaio sintético homologado.', 'GATES_ABERTOS');
        }
        $this->validarIdentificador($operador, 'operador');
        $this->validarIdentificador($pacoteId, 'pacote');
        if (trim($motivo) === '') {
            throw new DiagnosticoLegadoException('Motivo do mapa obrigatório.', 'MOTIVO_AUSENTE');
        }
        if ($revisaoEsperada < 1) {
            throw new DiagnosticoLegadoException('Revisão esperada do pacote inválida.', 'REVISAO_INVALIDA');
        }
        $saidaValida = GuardaCaminhos::raizExistente($saida, 'saída');
        $ancoraValida = GuardaCaminhos::raizExistente($ancora, 'âncora');
        $saidaCanonica = (string) realpath($saidaValida);
        $ancoraCanonica = (string) realpath($ancoraValida);
        if ($saidaCanonica === $ancoraCanonica) {
            throw new DiagnosticoLegadoException('Saída e âncora precisam ser raízes distintas.', 'CAMINHO_INVALIDO');
        }
        $raizes = [$saidaCanonica, $ancoraCanonica];
        $this->garantirRegistroExterno($autorizacoes, $raizes);

        $mapaReal = realpath($mapaArquivo);
        if ($mapaReal === false) {
            throw new DiagnosticoLegadoException('Arquivo de mapa ausente.', 'MAPA_INVALIDO');
        }
        foreach ($raizes as $raiz) {
            if ($mapaReal === $raiz || str_starts_with($mapaReal, rtrim($raiz, '/').'/')) {
                throw new DiagnosticoLegadoException('Arquivo de mapa deve ser externo ao pacote e à âncora.', 'CAMINHO_INSEGURO');
            }
        }
        $limite = (int) (config('legado.limites.bytes_arquivo') ?? 524288);
        $leituraMapa = GuardaCaminhos::lerArquivoEstavel($mapaReal, $limite);
        $mapaSha = $leituraMapa['sha256'];
        try {
            $bruto = json_decode($leituraMapa['conteudo'], true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new DiagnosticoLegadoException('Arquivo de mapa inválido.', 'MAPA_INVALIDO');
        }
        if (! is_array($bruto) || array_is_list($bruto)) {
            throw new DiagnosticoLegadoException('Arquivo de mapa inválido.', 'MAPA_INVALIDO');
        }
        foreach (array_keys($bruto) as $chave) {
            if (! is_string($chave) || ! in_array($chave, ['mapa_id', 'versao', 'descricao', 'fontes', 'pacote_sha256'], true)) {
                throw new DiagnosticoLegadoException('Mapa contém campo não permitido.', 'MAPA_INVALIDO');
            }
        }
        $mapaId = $bruto['mapa_id'] ?? null;
        if (! is_string($mapaId) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $mapaId) !== 1 || preg_match('/[A-Za-z]/', $mapaId) !== 1 || Redator::texto($mapaId) !== $mapaId) {
            throw new DiagnosticoLegadoException('Identificador de mapa inválido.', 'MAPA_INVALIDO');
        }
        $versao = $bruto['versao'] ?? null;
        if (! is_int($versao) || $versao < 1) {
            throw new DiagnosticoLegadoException('Versão de mapa inválida.', 'MAPA_INVALIDO');
        }
        $pacoteSha = $bruto['pacote_sha256'] ?? null;
        if (! is_string($pacoteSha) || preg_match('/^[0-9a-f]{64}$/', $pacoteSha) !== 1) {
            throw new DiagnosticoLegadoException('Mapa sem vínculo assinado com o manifesto do pacote.', 'MAPA_INVALIDO');
        }
        $fontesMapa = $bruto['fontes'] ?? null;
        if (! is_array($fontesMapa) || $fontesMapa === [] || ! array_is_list($fontesMapa)) {
            throw new DiagnosticoLegadoException('Fontes do mapa inválidas.', 'MAPA_INVALIDO');
        }
        $fontesDeclaradas = [];
        foreach ($fontesMapa as $fonteMapa) {
            if (! is_array($fonteMapa) || array_is_list($fonteMapa)) {
                throw new DiagnosticoLegadoException('Fonte do mapa inválida.', 'MAPA_INVALIDO');
            }
            foreach (array_keys($fonteMapa) as $chave) {
                if (! is_string($chave) || ! in_array($chave, ['fonte_id', 'classe_acesso', 'itens'], true)) {
                    throw new DiagnosticoLegadoException('Fonte do mapa contém campo não permitido.', 'MAPA_INVALIDO');
                }
            }
            $fonteId = $fonteMapa['fonte_id'] ?? null;
            $classe = $fonteMapa['classe_acesso'] ?? null;
            if (! is_string($fonteId)) {
                throw new DiagnosticoLegadoException('Fonte do mapa inválida.', 'MAPA_INVALIDO');
            }
            $this->validarIdentificador($fonteId, 'fonte');
            if (! is_string($classe) || ! in_array($classe, (array) config('legado.classes', []), true)) {
                throw new DiagnosticoLegadoException('Classe de acesso do mapa inválida.', 'MAPA_INVALIDO');
            }
            if (isset($fontesDeclaradas[$fonteId])) {
                throw new DiagnosticoLegadoException('Fonte repetida no mapa.', 'MAPA_INVALIDO');
            }
            if (! is_array($fonteMapa['itens'] ?? null) || ! array_is_list($fonteMapa['itens']) || $fonteMapa['itens'] === []) {
                throw new DiagnosticoLegadoException('Itens da fonte do mapa inválidos.', 'MAPA_INVALIDO');
            }
            $fontesDeclaradas[$fonteId] = ['fonte_id' => $fonteId, 'classe_acesso' => $classe, 'itens' => $fonteMapa['itens']];
        }

        $agora = CarbonImmutable::now('UTC');
        $autorizacaoRefs = [];
        $revalidacao = [];
        try {
            $authMeta = $this->policy->autorizar($operador, 'mapear', 'fontes.json', 'metadados', $autorizacoes, $raizes, $agora, null, $pacoteSha);
            $autorizacaoRefs[] = $authMeta['autorizacao_id'];
            $revalidacao[] = ['fonte_id' => 'fontes.json', 'classe_acesso' => 'metadados', 'acao' => 'mapear', 'autorizacao_id' => $authMeta['autorizacao_id'], 'prova_hash' => $authMeta['prova_hash']];
            foreach ($fontesDeclaradas as $fonteId => $fonteMapa) {
                $auth = $this->policy->autorizar($operador, 'mapear', $fonteId, $fonteMapa['classe_acesso'], $autorizacoes, $raizes, $agora, null, $pacoteSha);
                $autorizacaoRefs[] = $auth['autorizacao_id'];
                $revalidacao[] = ['fonte_id' => $fonteId, 'classe_acesso' => $fonteMapa['classe_acesso'], 'acao' => 'mapear', 'autorizacao_id' => $auth['autorizacao_id'], 'prova_hash' => $auth['prova_hash']];
            }
        } catch (AutorizacaoLegadoException $e) {
            $this->registro->registrarNegativa($ancoraValida, $pacoteId, [
                'ocorrido_em' => $agora->format('Y-m-d\TH:i:s\Z'),
                'pacote_id' => $pacoteId,
                'operador_ref' => $operador,
                'acao' => 'mapear',
                'resultado' => 'negado',
                'motivo_codigo' => $e->codigo(),
            ]);
            throw $e;
        }

        $aberto = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
        if ($aberto['manifesto_sha256'] !== $pacoteSha) {
            throw new DiagnosticoLegadoException('Prova não vincula o manifesto atual do pacote.', 'PACOTE_ALTERADO');
        }
        if ($aberto['revisao'] !== $revisaoEsperada) {
            throw new DiagnosticoLegadoException('Revisão do pacote obsoleta; recarregue e tente novamente.', 'REVISAO_OBSOLETA');
        }
        $manifestoAnterior = $aberto['manifesto'];
        $manifestoSha = $aberto['manifesto_sha256'];
        $inventarioItens = $aberto['artefatos']['inventario'] ?? null;
        if (! is_array($inventarioItens)) {
            throw new DiagnosticoLegadoException('Inventário do pacote ausente.', 'INVENTARIO_INDISPONIVEL');
        }
        $inventarioPorFonte = [];
        $inventarioPorId = [];
        $fontesPacote = [];
        foreach ($inventarioItens as $itemInventario) {
            if (! is_string($itemInventario['item_id'] ?? null) || ! is_string($itemInventario['fonte_id'] ?? null) || ! is_string($itemInventario['tipo'] ?? null)) {
                throw new DiagnosticoLegadoException('Inventário do pacote inválido.', 'INVENTARIO_INDISPONIVEL');
            }
            $inventarioPorId[$itemInventario['item_id']] = $itemInventario;
            $inventarioPorFonte[$itemInventario['fonte_id']] = $itemInventario;
            if ($itemInventario['tipo'] === 'fonte') {
                $fontesPacote[$itemInventario['fonte_id']] = $itemInventario;
            }
        }
        $idsPacote = array_keys($fontesPacote);
        $idsMapa = array_keys($fontesDeclaradas);
        sort($idsPacote);
        sort($idsMapa);
        if ($idsPacote !== $idsMapa) {
            throw new DiagnosticoLegadoException('Mapa deve cobrir exatamente as fontes do pacote, sem fonte desconhecida.', 'MAPA_DE_OUTRA_FONTE');
        }
        foreach ($fontesDeclaradas as $fonteId => $fonteMapa) {
            $classePacote = (string) ($fontesPacote[$fonteId]['classe_acesso'] ?? '');
            if ($classePacote !== $fonteMapa['classe_acesso']) {
                throw new DiagnosticoLegadoException('Classe de acesso do mapa diverge do inventário.', 'CLASSE_DIVERGENTE');
            }
        }
        $classesExtras = [];
        foreach ($inventarioItens as $itemInventario) {
            $fonteIdItem = (string) $itemInventario['fonte_id'];
            $classeItem = $itemInventario['classe_acesso'] ?? null;
            if (is_string($classeItem) && isset($fontesDeclaradas[$fonteIdItem]) && in_array($classeItem, (array) config('legado.classes', []), true)) {
                $chave = $fonteIdItem.'|'.$classeItem;
                if (! isset($classesExtras[$chave])) {
                    $classesExtras[$chave] = ['fonte_id' => $fonteIdItem, 'classe_acesso' => $classeItem];
                }
            }
        }
        foreach ($classesExtras as $extra) {
            $jaAutorizado = false;
            foreach ($revalidacao as $rev) {
                if ($rev['fonte_id'] === $extra['fonte_id'] && $rev['classe_acesso'] === $extra['classe_acesso']) {
                    $jaAutorizado = true;
                }
            }
            if (! $jaAutorizado) {
                $authExtra = $this->policy->autorizar($operador, 'mapear', $extra['fonte_id'], $extra['classe_acesso'], $autorizacoes, $raizes, $agora, null, $pacoteSha);
                $autorizacaoRefs[] = $authExtra['autorizacao_id'];
                $revalidacao[] = ['fonte_id' => $extra['fonte_id'], 'classe_acesso' => $extra['classe_acesso'], 'acao' => 'mapear', 'autorizacao_id' => $authExtra['autorizacao_id'], 'prova_hash' => $authExtra['prova_hash']];
            }
        }
        $mapaAnteriorRaw = $aberto['artefatos_conteudo']['mapa'] ?? null;
        $mapaAnteriorSha = null;
        if (is_string($mapaAnteriorRaw)) {
            $mapaAnteriorSha = hash('sha256', $mapaAnteriorRaw);
            $anterior = json_decode($mapaAnteriorRaw, true);
            if (! is_array($anterior) || ! is_string($anterior['mapa_id'] ?? null) || ! is_int($anterior['versao'] ?? null)) {
                throw new DiagnosticoLegadoException('Mapa anterior corrompido.', 'MANIFESTO_INVALIDO');
            }
            if ($anterior['mapa_id'] !== $mapaId || $versao !== $anterior['versao'] + 1) {
                throw new DiagnosticoLegadoException('Mapa deve preservar identidade e incrementar a versão anterior.', 'VERSAO_MAPA_INVALIDA');
            }
        } elseif ($versao !== 1) {
            throw new DiagnosticoLegadoException('Primeiro mapa do pacote precisa ter versão 1.', 'VERSAO_MAPA_INVALIDA');
        }

        $cobertos = [];
        $pendenciasMapa = [];
        $itensNormalizados = [];
        $fontesNormalizadas = [];
        foreach ($fontesDeclaradas as $fonteId => $fonteMapa) {
            $classe = $fonteMapa['classe_acesso'];
            $itensFonte = [];
            foreach ($fonteMapa['itens'] as $entrada) {
                if (! is_array($entrada) || array_is_list($entrada)) {
                    throw new DiagnosticoLegadoException('Item de mapa inválido.', 'MAPA_INVALIDO');
                }
                $chavesPermitidas = ['item_origem_ids', 'tipo', 'nulidade', 'unidade', 'fuso', 'destinos_logicos', 'destino_status', 'transformacao', 'referencia_normativa', 'tratamento', 'justificativa', 'aceite_ref', 'caso_sintetico_ref', 'categoria_semantica', 'regra_calculo', 'caso_comparacao', 'em_triagem'];
                foreach (array_keys($entrada) as $chave) {
                    if (! is_string($chave) || ! in_array($chave, $chavesPermitidas, true)) {
                        throw new DiagnosticoLegadoException('Item de mapa contém campo não permitido.', 'MAPA_INVALIDO');
                    }
                }
                $idsOrigem = $entrada['item_origem_ids'] ?? null;
                if (! is_array($idsOrigem) || $idsOrigem === [] || ! array_is_list($idsOrigem)) {
                    throw new DiagnosticoLegadoException('Item de mapa sem origem declarada.', 'MAPA_INVALIDO');
                }
                $idsOrigemNorm = [];
                foreach ($idsOrigem as $idOrigem) {
                    if (! is_string($idOrigem) || $idOrigem === '') {
                        throw new DiagnosticoLegadoException('Origem de mapa inválida.', 'MAPA_INVALIDO');
                    }
                    if (! isset($inventarioPorId[$idOrigem])) {
                        throw new DiagnosticoLegadoException('Item de mapa não existe no inventário.', 'ITEM_DESCONHECIDO');
                    }
                    if ($inventarioPorId[$idOrigem]['fonte_id'] !== $fonteId) {
                        throw new DiagnosticoLegadoException('Item de mapa pertence a outra fonte.', 'ITEM_OUTRA_FONTE');
                    }
                    if (isset($cobertos[$idOrigem])) {
                        throw new DiagnosticoLegadoException('Item de mapa coberto mais de uma vez.', 'ITEM_DUPLICADO');
                    }
                    $cobertos[$idOrigem] = true;
                    $idsOrigemNorm[] = $idOrigem;
                }
                $tipo = $entrada['tipo'] ?? null;
                if (! is_string($tipo) || ! in_array($tipo, ['texto', 'inteiro', 'decimal', 'data', 'booleano', 'referencia', 'objeto'], true)) {
                    throw new DiagnosticoLegadoException('Tipo de item de mapa inválido.', 'MAPA_INVALIDO');
                }
                $nulidade = $entrada['nulidade'] ?? null;
                if (! is_string($nulidade) || ! in_array($nulidade, ['obrigatorio', 'opcional', 'nulo_como_zero'], true)) {
                    throw new DiagnosticoLegadoException('Nulidade de item de mapa inválida.', 'MAPA_INVALIDO');
                }
                $unidade = $entrada['unidade'] ?? null;
                if ($unidade !== null && ! is_string($unidade)) {
                    throw new DiagnosticoLegadoException('Unidade de item de mapa inválida.', 'MAPA_INVALIDO');
                }
                $fuso = $entrada['fuso'] ?? null;
                if ($fuso !== null && ! is_string($fuso)) {
                    throw new DiagnosticoLegadoException('Fuso de item de mapa inválido.', 'MAPA_INVALIDO');
                }
                if ($tipo === 'decimal' && ($unidade === null || trim($unidade) === '')) {
                    throw new DiagnosticoLegadoException('Campo decimal exige unidade declarada.', 'UNIDADE_AUSENTE');
                }
                if ($tipo === 'data' && $fuso !== 'America/Bahia') {
                    throw new DiagnosticoLegadoException('Campo data exige fuso America/Bahia (D1/D2).', 'FUSO_INVALIDO');
                }
                if ($tipo !== 'data' && $fuso !== null) {
                    throw new DiagnosticoLegadoException('Fuso só é permitido em campo data.', 'FUSO_INVALIDO');
                }
                $destinos = $entrada['destinos_logicos'] ?? null;
                if (! is_array($destinos) || ! array_is_list($destinos)) {
                    throw new DiagnosticoLegadoException('Destinos lógicos inválidos.', 'MAPA_INVALIDO');
                }
                $destinosNorm = [];
                foreach ($destinos as $destino) {
                    if (! is_string($destino) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,119}$/', $destino) !== 1 || Redator::texto($destino) !== $destino || isset($destinosNorm[$destino])) {
                        throw new DiagnosticoLegadoException('Destino lógico inválido ou repetido.', 'DESTINO_INVALIDO');
                    }
                    $destinosNorm[$destino] = true;
                }
                $destinoStatus = $entrada['destino_status'] ?? null;
                if (! is_string($destinoStatus) || ! in_array($destinoStatus, ['proposto', 'homologado', 'sem_destino'], true)) {
                    throw new DiagnosticoLegadoException('Status de destino inválido.', 'MAPA_INVALIDO');
                }
                $tratamento = $entrada['tratamento'] ?? null;
                if (! is_string($tratamento) || ! in_array($tratamento, ['mapear', 'descarte_proposto', 'descarte_aceito', 'pendente'], true)) {
                    throw new DiagnosticoLegadoException('Tratamento de item de mapa inválido.', 'MAPA_INVALIDO');
                }
                $justificativa = is_string($entrada['justificativa'] ?? null) && trim($entrada['justificativa']) !== '' ? Redator::texto($entrada['justificativa']) : null;
                $aceiteRef = is_string($entrada['aceite_ref'] ?? null) && trim($entrada['aceite_ref']) !== '' ? Redator::texto($entrada['aceite_ref']) : null;
                $casoRef = is_string($entrada['caso_sintetico_ref'] ?? null) && trim($entrada['caso_sintetico_ref']) !== '' ? Redator::texto($entrada['caso_sintetico_ref']) : null;
                $referencia = is_string($entrada['referencia_normativa'] ?? null) && trim($entrada['referencia_normativa']) !== '' ? Redator::texto($entrada['referencia_normativa']) : null;
                $categoria = $entrada['categoria_semantica'] ?? null;
                $categorias = ['pessoa', 'usuario_zoom', 'identidade_zoom', 'nome_historico', 'vinculo_confirmado', 'valor_declarativo', 'lancamento_real', 'total_declarado', 'detalhe', 'contato_z', 'outro'];
                if (! is_string($categoria) || ! in_array($categoria, $categorias, true)) {
                    throw new DiagnosticoLegadoException('Categoria semântica obrigatória ou inválida.', 'CATEGORIA_INVALIDA');
                }
                if ($categoria === 'contato_z' && $classe !== 'kit') {
                    throw new DiagnosticoLegadoException('Contato Z é exclusivo da classe Kit.', 'CONTATO_Z_FORA_KIT');
                }
                $emTriagem = $entrada['em_triagem'] ?? null;
                if ($emTriagem !== null && ! is_bool($emTriagem)) {
                    throw new DiagnosticoLegadoException('Em_triagem inválido.', 'MAPA_INVALIDO');
                }
                if ($destinoStatus === 'homologado') {
                    throw new DiagnosticoLegadoException('Destino não pode ser homologado no diagnóstico preparatório; use proposto.', 'DESTINO_NAO_HOMOLOGAVEL');
                }
                $transformacaoNorm = null;
                if (($entrada['transformacao'] ?? null) !== null) {
                    $transformacaoNorm = $this->transformacao->validar($entrada['transformacao']);
                }
                $tiposInventario = [];
                $expOrigem = [];
                $critOrigem = [];
                foreach ($idsOrigemNorm as $idOrigem) {
                    $tiposInventario[] = (string) ($inventarioPorId[$idOrigem]['tipo'] ?? '');
                    if (($inventarioPorId[$idOrigem]['tipo'] ?? '') === 'formula') {
                        $expOrigem[] = $inventarioPorId[$idOrigem]['expressao_redigida'] ?? null;
                        $critOrigem[] = $inventarioPorId[$idOrigem]['criterio_comparacao'] ?? null;
                    }
                }
                $ehFormula = in_array('formula', $tiposInventario, true);
                $pendenciaEntrada = [];
                if ($tratamento === 'mapear') {
                    if ($destinosNorm === [] || $destinoStatus === 'sem_destino') {
                        $pendenciaEntrada[] = 'DESTINO_NAO_DECLARADO';
                    }
                    if ($referencia === null) {
                        $pendenciaEntrada[] = 'REFERENCIA_NORMATIVA_AUSENTE';
                    }
                    if ($justificativa === null) {
                        $pendenciaEntrada[] = 'JUSTIFICATIVA_AUSENTE';
                    }
                }
                if ($tratamento === 'descarte_proposto') {
                    $pendenciaEntrada[] = 'DESCARTE_PROPOSTO_SEM_ACEITE';
                    if ($justificativa === null) {
                        $pendenciaEntrada[] = 'JUSTIFICATIVA_AUSENTE';
                    }
                }
                $aceiteValidado = false;
                $aceiteHash = null;
                if ($tratamento === 'descarte_aceito') {
                    if ($justificativa === null) {
                        $pendenciaEntrada[] = 'JUSTIFICATIVA_AUSENTE';
                    }
                    if ($aceiteRef === null) {
                        $pendenciaEntrada[] = 'DESCARTE_SEM_ACEITE';
                    } elseif ($justificativa !== null) {
                        $aceiteHash = hash('sha256', JsonCanonico::codificar([
                            'fonte_id' => $fonteId,
                            'item_origem_ids' => $idsOrigemNorm,
                            'justificativa' => $justificativa,
                            'mapa_id' => $mapaId,
                            'mapa_versao' => $versao,
                        ]));
                        try {
                            $authAceite = $this->policy->autorizar($operador, 'aceitar', $fonteId, $classe, $autorizacoes, $raizes, $agora, null, $pacoteSha, $aceiteHash);
                            if ($authAceite['autorizacao_id'] === $aceiteRef && $authAceite['aprovador_ref'] !== $operador) {
                                $aceiteValidado = true;
                                $revalidacao[] = ['fonte_id' => $fonteId, 'classe_acesso' => $classe, 'acao' => 'aceitar', 'autorizacao_id' => $authAceite['autorizacao_id'], 'prova_hash' => $authAceite['prova_hash'], 'aceite_hash' => $aceiteHash];
                                $autorizacaoRefs[] = $authAceite['autorizacao_id'];
                            }
                        } catch (AutorizacaoLegadoException) {
                            $aceiteValidado = false;
                        }
                        if (! $aceiteValidado) {
                            $pendenciaEntrada[] = 'ACEITE_NAO_VERIFICADO';
                        }
                    }
                }
                if ($tratamento === 'pendente') {
                    $pendenciaEntrada[] = 'ITEM_PENDENTE';
                }
                $regraCalculo = is_string($entrada['regra_calculo'] ?? null) && trim($entrada['regra_calculo']) !== '' ? Redator::texto($entrada['regra_calculo']) : null;
                $casoComparacao = null;
                if ($ehFormula) {
                    if ($transformacaoNorm === null || $casoRef === null) {
                        $pendenciaEntrada[] = 'FORMULA_SEM_REGRA_OU_CASO';
                    }
                    if ($regraCalculo === null || $expOrigem === [] || in_array(null, $expOrigem, true) || in_array(null, $critOrigem, true)) {
                        $pendenciaEntrada[] = 'FORMULA_SEM_EXPRESSAO_ORIGEM';
                    }
                    if ($transformacaoNorm !== null && ($transformacaoNorm['regra_id'] !== 'soma_simples' || $regraCalculo === null || preg_match('/^=SOMA\(/i', trim($regraCalculo)) !== 1)) {
                        $pendenciaEntrada[] = 'FORMULA_REGRA_DIVERGENTE';
                    }
                    $caso = $entrada['caso_comparacao'] ?? null;
                    if (! is_array($caso) || ! array_key_exists('entrada', $caso) || ! array_key_exists('saida_esperada', $caso)) {
                        $pendenciaEntrada[] = 'FORMULA_SEM_CASO_COMPARACAO';
                    } elseif ($transformacaoNorm !== null) {
                        try {
                            $calculado = $this->transformacao->aplicar($transformacaoNorm, $caso['entrada']);
                            if ($calculado !== $caso['saida_esperada']) {
                                $pendenciaEntrada[] = 'FORMULA_CASO_DIVERGENTE';
                            } else {
                                $casoComparacao = ['entrada' => $caso['entrada'], 'saida_esperada' => $caso['saida_esperada'], 'verificado' => true];
                            }
                        } catch (DiagnosticoLegadoException) {
                            $pendenciaEntrada[] = 'FORMULA_CASO_INCOMPATIVEL';
                        }
                    }
                }
                if (in_array($categoria, ['pessoa', 'nome_historico', 'vinculo_confirmado', 'contato_z'], true) && $emTriagem !== true) {
                    $pendenciaEntrada[] = 'LEGADO_NOMINAL_EM_TRIAGEM_OBRIGATORIO';
                }
                if ($nulidade === 'nulo_como_zero' && ($transformacaoNorm === null || $transformacaoNorm['regra_id'] !== 'nulo_para_zero')) {
                    $pendenciaEntrada[] = 'NULIDADE_SEM_REGRA';
                }
                foreach ($pendenciaEntrada as $codigoPendencia) {
                    $pendenciasMapa[] = [
                        'codigo' => $codigoPendencia,
                        'fonte_id' => $fonteId,
                        'item_origem_ids' => $idsOrigemNorm,
                    ];
                }
                $itemNorm = [
                    'fonte_id' => $fonteId,
                    'item_origem_ids' => $idsOrigemNorm,
                    'tipo' => $tipo,
                    'nulidade' => $nulidade,
                    'unidade' => $unidade === null ? null : Redator::texto($unidade),
                    'fuso' => $fuso,
                    'destinos_logicos' => array_keys($destinosNorm),
                    'destino_status' => $destinoStatus,
                    'transformacao' => $transformacaoNorm,
                    'referencia_normativa' => $referencia,
                    'tratamento' => $tratamento,
                    'justificativa' => $justificativa,
                    'aceite_ref' => $aceiteRef,
                    'caso_sintetico_ref' => $casoRef,
                    'categoria_semantica' => $categoria,
                    'regra_calculo' => $regraCalculo,
                    'expressoes_origem' => $expOrigem,
                    'criterios_origem' => $critOrigem,
                    'caso_comparacao' => $casoComparacao,
                    'aceite_verificado' => $aceiteValidado,
                    'aceite_hash' => $aceiteHash,
                    'em_triagem' => $emTriagem,
                    'pendencias' => array_values(array_unique($pendenciaEntrada)),
                ];
                $itensFonte[] = $itemNorm;
                $itensNormalizados[] = $itemNorm;
            }
            $fontesNormalizadas[] = ['fonte_id' => $fonteId, 'classe_acesso' => $classe, 'itens' => $itensFonte];
        }

        foreach ($inventarioPorId as $itemId => $itemInventario) {
            if (! isset($cobertos[$itemId])) {
                $pendenciasMapa[] = [
                    'codigo' => 'ITEM_NAO_MAPEADO',
                    'fonte_id' => (string) $itemInventario['fonte_id'],
                    'item_origem_ids' => [$itemId],
                ];
            }
        }
        foreach ((array) ($aberto['artefatos']['pendencias'] ?? []) as $pendenciaPacote) {
            if (($pendenciaPacote['estado'] ?? 'aberta') === 'aberta') {
                $pendenciasMapa[] = [
                    'codigo' => 'PENDENCIA_PACOTE',
                    'pendencia_id' => (string) ($pendenciaPacote['pendencia_id'] ?? ''),
                    'fonte_id' => (string) ($pendenciaPacote['escopo_bloqueado'] ?? ''),
                    'item_origem_ids' => array_values(array_map('strval', (array) ($pendenciaPacote['item_refs'] ?? []))),
                ];
            }
        }
        $mapaCompleto = $pendenciasMapa === [];
        $mapaDoc = [
            'schema_version' => '1.0.0',
            'mapa_id' => $mapaId,
            'versao' => $versao,
            'versao_anterior_sha256' => $mapaAnteriorSha,
            'autor_ref' => $operador,
            'motivo' => Redator::texto($motivo),
            'criado_em' => $agora->format('Y-m-d\TH:i:s\Z'),
            'revisao_pacote_esperada' => $revisaoEsperada,
            'pacote_sha256' => $pacoteSha,
            'regras_versao' => TransformacaoDeclarativa::VERSAO,
            'fontes' => $fontesNormalizadas,
            'itens' => $itensNormalizados,
            'pendencias_mapa' => $pendenciasMapa,
            'mapa_completo' => $mapaCompleto,
            'estado' => 'preparatorio',
        ];
        $mapaJson = JsonCanonico::codificar($mapaDoc)."\n";

        $artefatos = [];
        foreach (['inventario', 'pendencias', 'resumo'] as $obrigatorio) {
            $conteudo = $aberto['artefatos_conteudo'][$obrigatorio] ?? null;
            if (! is_string($conteudo)) {
                throw new DiagnosticoLegadoException('Artefato obrigatório do pacote ausente.', 'MANIFESTO_INVALIDO');
            }
            $artefatos[] = [
                'id' => $obrigatorio,
                'tipo' => $obrigatorio === 'inventario' || $obrigatorio === 'pendencias' ? 'jsonl' : 'csv_resumo',
                'arquivo' => $obrigatorio === 'resumo' ? 'resumo.csv' : $obrigatorio.'.jsonl',
                'conteudo' => $conteudo,
            ];
        }
        $artefatos[] = ['id' => 'mapa', 'tipo' => 'mapa', 'arquivo' => 'mapa.json', 'conteudo' => $mapaJson, 'registros' => 0];

        $manifestoBase = $manifestoAnterior;
        unset($manifestoBase['criado_em'], $manifestoBase['revisao'], $manifestoBase['anterior_hash'], $manifestoBase['artefatos']);
        $manifestoBase['execucao_id'] = (string) Str::uuid();
        $manifestoBase['operador_ref'] = $operador;
        $manifestoBase['mapa_versao'] = $mapaId.'@v'.$versao;
        $manifestoBase['regras_versao'] = TransformacaoDeclarativa::VERSAO;
        $manifestoBase['parametros_hash'] = hash('sha256', $mapaJson);
        $manifestoBase['autorizacao_refs'] = array_values(array_unique(array_merge((array) $manifestoAnterior['autorizacao_refs'], $autorizacaoRefs)));
        $manifestoBase['estado'] = 'parcial';
        $manifestoBase['mapa_completo'] = $mapaCompleto;

        $revalidar = function () use ($revalidacao, $operador, $autorizacoes, $raizes, $mapaReal, $limite, $mapaSha, $saidaValida, $ancoraValida, $pacoteId, $revisaoEsperada, $manifestoSha, $mapaAnteriorRaw, $pacoteSha): void {
            $agora = CarbonImmutable::now('UTC');
            foreach ($revalidacao as $item) {
                $auth = $this->policy->autorizar($operador, $item['acao'], $item['fonte_id'], $item['classe_acesso'], $autorizacoes, $raizes, $agora, null, $pacoteSha, $item['aceite_hash'] ?? null);
                if ($auth['autorizacao_id'] !== $item['autorizacao_id'] || $auth['prova_hash'] !== $item['prova_hash']) {
                    throw new AutorizacaoLegadoException('Autorização divergente na gravação do mapa.', 'AUTORIZACAO_ESCOPO');
                }
            }
            $atualMapa = GuardaCaminhos::lerArquivoEstavel($mapaReal, $limite);
            if (! hash_equals($mapaSha, $atualMapa['sha256'])) {
                throw new DiagnosticoLegadoException('Arquivo de mapa alterado antes do commit.', 'MAPA_ALTERADO');
            }
            $atual = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
            if ($atual['revisao'] !== $revisaoEsperada) {
                throw new DiagnosticoLegadoException('Revisão do pacote mudou durante a gravação do mapa.', 'REVISAO_OBSOLETA');
            }
            if ($atual['manifesto_sha256'] !== $manifestoSha) {
                throw new DiagnosticoLegadoException('Pacote alterado durante a gravação do mapa.', 'PACOTE_ALTERADO');
            }
            if (($atual['artefatos_conteudo']['mapa'] ?? null) !== $mapaAnteriorRaw) {
                throw new DiagnosticoLegadoException('Mapa anterior alterado durante a gravação.', 'MAPA_ALTERADO');
            }
        };

        $trilha = app(TrilhaDiagnostico::class);
        $trilha->registrar($operador, 'mapa_validado', 'cli', $mapaId.'@v'.$versao, $manifestoBase['execucao_id'], 'Mapa versionado validado contra inventário e regras declarativas.', 'confirmado', $agora);
        $manifesto = $this->registro->publicar($manifestoBase, $artefatos, $trilha, $saidaValida, $ancoraValida, $revalidar);

        return [
            'mapa_versao' => $mapaId.'@v'.$versao,
            'revisao' => (int) $manifesto['revisao'],
            'itens_mapeados' => count($itensNormalizados),
            'pendencias_mapa' => count($pendenciasMapa),
            'mapa_completo' => $mapaCompleto,
            'estado' => 'preparatorio',
        ];
    }

    private function validarIdentificador(string $valor, string $rotulo): void
    {
        if (trim($valor) === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $valor) !== 1 || preg_match('/[A-Za-z]/', $valor) !== 1 || Redator::texto($valor) !== $valor) {
            throw new DiagnosticoLegadoException("Identificador de {$rotulo} inválido.", strtoupper($rotulo).'_INVALIDO');
        }
    }

    /**
     * @param  list<string>  $raizes
     */
    private function garantirRegistroExterno(string $autorizacoes, array $raizes): void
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
}
