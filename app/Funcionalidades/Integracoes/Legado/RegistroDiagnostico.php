<?php

namespace App\Funcionalidades\Integracoes\Legado;

use Carbon\CarbonImmutable;
use JsonException;
use Throwable;

class RegistroDiagnostico
{
    /**
     * Publica uma geração imutável sob lock, com trilha encadeada, manifesto
     * validado e cabeça em custódia independente. Revalida autorização no commit.
     *
     * @param  array<string, mixed>  $manifestoBase
     * @param  list<array{id: string, tipo: string, arquivo: string, conteudo: string, registros?: int}>  $artefatos
     * @return array<string, mixed>
     */
    public function publicar(
        array $manifestoBase,
        array $artefatos,
        TrilhaDiagnostico $trilha,
        string $dirSaida,
        string $dirAncora,
        callable $revalidar,
    ): array {
        $saida = GuardaCaminhos::criarRaizPrivada($dirSaida, 'saída');
        $ancora = GuardaCaminhos::criarRaizPrivada($dirAncora, 'âncora');
        $pacoteId = (string) ($manifestoBase['pacote_id'] ?? '');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $pacoteId) !== 1) {
            throw new DiagnosticoLegadoException('Identificador de pacote inválido.', 'PACOTE_INVALIDO');
        }

        $fpSaida = $this->abrirTrava($saida.'/.lock-saida');
        $fpAncora = null;
        $tmp = null;
        $alvo = null;
        try {
            $this->fixarPacoteDaSaida($saida, $pacoteId, $ancora);
            $fpAncora = $this->abrirTrava($ancora.'/.lock-'.$pacoteId);
            $arquivoAncora = $ancora.'/'.$pacoteId.'.json';
            $revisao = 1;
            $anteriorHash = null;
            if (file_exists($arquivoAncora)) {
                $atual = $this->verificarCadeia($saida, $ancora, $pacoteId);
                $revisao = (int) $atual['revisao'] + 1;
                $anteriorHash = (string) $atual['manifesto_sha256'];
            }
            $geracoes = $saida.'/geracoes';
            if (is_link($geracoes)) {
                throw new DiagnosticoLegadoException('Caminho de gerações inseguro.', 'CAMINHO_INSEGURO');
            }
            if (! is_dir($geracoes) && ! @mkdir($geracoes, 0700)) {
                throw new DiagnosticoLegadoException('Não foi possível criar gerações do pacote.', 'GRAVACAO_FALHA');
            }
            @chmod($geracoes, 0700);
            $geracao = sprintf('%04d', $revisao);
            $alvo = $geracoes.'/'.$geracao;
            if (file_exists($alvo) || is_link($alvo)) {
                // Geração órfã (interrupção entre rename e cabeça): preservar em quarentena, sem sobrescrever.
                if (is_link($alvo) || ! is_dir($alvo)) {
                    throw new DiagnosticoLegadoException('Colisão insegura de geração do diagnóstico.', 'COLISAO_GERACAO');
                }
                $orfas = $geracoes.'/.orfas';
                if (is_link($orfas)) {
                    throw new DiagnosticoLegadoException('Quarentena de gerações insegura.', 'CAMINHO_INSEGURO');
                }
                if (! is_dir($orfas) && ! @mkdir($orfas, 0700)) {
                    throw new DiagnosticoLegadoException('Não foi possível preparar quarentena de gerações.', 'GRAVACAO_FALHA');
                }
                @chmod($orfas, 0700);
                $orfao = $orfas.'/'.$geracao.'-'.bin2hex(random_bytes(6));
                if (! @rename($alvo, $orfao)) {
                    throw new DiagnosticoLegadoException('Colisão de geração do diagnóstico.', 'COLISAO_GERACAO');
                }
                $trilha->registrar(
                    (string) ($manifestoBase['operador_ref'] ?? 'operador'),
                    'geracao_orfa_arquivada',
                    'cli',
                    'orfao:'.$geracao,
                    (string) ($manifestoBase['execucao_id'] ?? 'execucao'),
                    'Geração não confirmada arquivada em quarentena antes de nova tentativa.',
                );
            }
            $tmp = $geracoes.'/.tmp-'.bin2hex(random_bytes(8));
            if (! @mkdir($tmp, 0700)) {
                throw new DiagnosticoLegadoException('Não foi possível preparar a geração.', 'GRAVACAO_FALHA');
            }
            @chmod($tmp, 0700);

            $trilha->registrar(
                (string) ($manifestoBase['operador_ref'] ?? 'operador'),
                'publicacao_preparada',
                'cli',
                $pacoteId,
                (string) ($manifestoBase['execucao_id'] ?? 'execucao'),
                'Geração preparada para commit atômico.',
            );

            $artefatos[] = [
                'id' => 'trilha',
                'tipo' => 'trilha',
                'arquivo' => 'trilha.jsonl',
                'conteudo' => $trilha->jsonl(),
                'registros' => count($trilha->eventos()),
            ];
            $entradas = [];
            $vistos = [];
            foreach ($artefatos as $artefato) {
                $id = $artefato['id'];
                $arquivo = $artefato['arquivo'];
                if (preg_match('/^[a-z0-9][a-z0-9_-]{0,60}$/', $id) !== 1
                    || preg_match('/^[a-z0-9][a-z0-9._-]{0,80}$/', $arquivo) !== 1
                    || isset($vistos[$id])
                ) {
                    throw new DiagnosticoLegadoException('Artefato de diagnóstico inválido.', 'MANIFESTO_INVALIDO');
                }
                $vistos[$id] = true;
                $destino = $tmp.'/'.$arquivo;
                GuardaCaminhos::escreverExclusivo($destino, (string) $artefato['conteudo']);
                $bytes = filesize($destino);
                $sha = hash_file('sha256', $destino);
                if ($bytes === false || $sha === false) {
                    throw new DiagnosticoLegadoException('Falha ao conferir artefato de diagnóstico.', 'GRAVACAO_FALHA');
                }
                $registros = $artefato['registros'] ?? $this->contarRegistros((string) $artefato['conteudo'], (string) ($artefato['tipo']));
                $entradas[] = [
                    'id' => $id,
                    'tipo' => $artefato['tipo'],
                    'localizador_relativo' => 'geracoes/'.$geracao.'/'.$arquivo,
                    'sha256' => $sha,
                    'bytes' => $bytes,
                    'registros' => (int) $registros,
                ];
            }
            $idsObrigatorios = ['inventario', 'pendencias', 'resumo', 'trilha'];
            foreach ($idsObrigatorios as $obrigatorio) {
                if (! isset($vistos[$obrigatorio])) {
                    throw new DiagnosticoLegadoException('Artefato obrigatório ausente.', 'MANIFESTO_INVALIDO');
                }
            }

            $manifesto = $manifestoBase;
            $manifesto['revisao'] = $revisao;
            $manifesto['anterior_hash'] = $anteriorHash;
            $manifesto['criado_em'] ??= CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z');
            $manifesto['artefatos'] = $entradas;
            $this->validarManifesto($manifesto, true);
            $conteudos = $this->conferirArtefatosNoDir($manifesto, $tmp, $geracao);
            $this->validarPendenciasConteudo($manifesto, (string) ($conteudos['pendencias'] ?? ''));

            // Revalidação obrigatória sob lock imediatamente antes do commit.
            $revalidar();

            $caminhoManifesto = $tmp.'/manifesto.json';
            GuardaCaminhos::escreverExclusivo($caminhoManifesto, json_encode($manifesto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
            $manifestoSha = hash_file('sha256', $caminhoManifesto);
            if ($manifestoSha === false) {
                throw new DiagnosticoLegadoException('Falha ao calcular integridade do manifesto.', 'GRAVACAO_FALHA');
            }

            if (file_exists($alvo)) {
                throw new DiagnosticoLegadoException('Colisão de geração do diagnóstico.', 'COLISAO_GERACAO');
            }
            if (! @rename($tmp, $alvo)) {
                throw new DiagnosticoLegadoException('Falha ao confirmar geração do diagnóstico.', 'GRAVACAO_FALHA');
            }
            $tmp = null;

            $dadosAncora = [
                'schema_version' => (string) ($manifesto['schema_version'] ?? '1.0.0'),
                'pacote_id' => $pacoteId,
                'revisao' => $revisao,
                'geracao' => $geracao,
                'manifesto_relativo' => 'geracoes/'.$geracao.'/manifesto.json',
                'manifesto_sha256' => $manifestoSha,
                'anterior_hash' => $anteriorHash,
                'atualizado_em' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'),
                'operador_ref' => (string) ($manifesto['operador_ref'] ?? ''),
            ];
            if (is_link($arquivoAncora)) {
                throw new DiagnosticoLegadoException('Cabeça do diagnóstico insegura.', 'CUSTODIA_FALHA');
            }
            if (file_exists($arquivoAncora)) {
                $statAncora = @lstat($arquivoAncora);
                if ($statAncora === false || ! is_file($arquivoAncora) || (int) $statAncora['nlink'] !== 1) {
                    throw new DiagnosticoLegadoException('Cabeça do diagnóstico insegura.', 'CUSTODIA_FALHA');
                }
            }
            $ancoraTmp = $ancora.'/.ancora-'.$pacoteId.'-'.bin2hex(random_bytes(6));
            try {
                GuardaCaminhos::escreverExclusivo($ancoraTmp, json_encode($dadosAncora, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
                if (! @rename($ancoraTmp, $arquivoAncora)) {
                    throw new DiagnosticoLegadoException('Falha ao confirmar cabeça do diagnóstico.', 'CUSTODIA_FALHA');
                }
                @chmod($arquivoAncora, 0600);
            } catch (Throwable $e) {
                @unlink($ancoraTmp);
                $this->removerDiretorio($alvo);
                throw $e instanceof DiagnosticoLegadoException ? $e : new DiagnosticoLegadoException('Falha ao confirmar cabeça do diagnóstico.', 'CUSTODIA_FALHA');
            }

            return $manifesto;
        } finally {
            if ($tmp !== null) {
                $this->removerDiretorio($tmp);
            }
            if (is_resource($fpAncora)) {
                flock($fpAncora, LOCK_UN);
                fclose($fpAncora);
            }
            flock($fpSaida, LOCK_UN);
            fclose($fpSaida);
        }
    }

    /**
     * @return array{manifesto: array<string, mixed>, manifesto_sha256: string, revisao: int, artefatos: array<string, list<array<string, mixed>>>, artefatos_conteudo: array<string, string>}
     */
    public function abrir(string $dirSaida, string $dirAncora, string $pacoteId): array
    {
        $saida = GuardaCaminhos::raizExistente($dirSaida, 'saída');
        $ancora = GuardaCaminhos::raizExistente($dirAncora, 'âncora');
        $cabeca = $this->verificarCadeia($saida, $ancora, $pacoteId);
        $manifesto = $cabeca['manifesto'];
        $artefatos = [];
        foreach ($manifesto['artefatos'] as $artefato) {
            $registros = [];
            if ($artefato['tipo'] === 'jsonl' || $artefato['tipo'] === 'trilha') {
                $conteudo = $cabeca['artefatos_conteudo'][$artefato['id']] ?? null;
                if (! is_string($conteudo)) {
                    throw new DiagnosticoLegadoException('Artefato de diagnóstico ausente.', 'MANIFESTO_INVALIDO');
                }
                $registros = $this->lerJsonlConteudo($conteudo);
            }
            $artefatos[(string) $artefato['id']] = $registros;
        }

        return [
            'manifesto' => $manifesto,
            'manifesto_sha256' => $cabeca['manifesto_sha256'],
            'revisao' => $cabeca['revisao'],
            'artefatos' => $artefatos,
            'artefatos_conteudo' => $cabeca['artefatos_conteudo'],
        ];
    }

    /**
     * @return array{revisao: int, manifesto_sha256: string, manifesto: array<string, mixed>, artefatos_conteudo: array<string, string>}
     */
    public function verificarCadeia(string $dirSaida, string $dirAncora, string $pacoteId): array
    {
        $saida = GuardaCaminhos::raizExistente($dirSaida, 'saída');
        $ancora = GuardaCaminhos::raizExistente($dirAncora, 'âncora');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $pacoteId) !== 1) {
            throw new DiagnosticoLegadoException('Identificador de pacote inválido.', 'PACOTE_INVALIDO');
        }
        if (is_file($saida.'/.pacote') || is_link($saida.'/.pacote')) {
            $vinculo = $this->lerVinculoPacote($saida);
            if ($vinculo === null || $vinculo['pacote_id'] !== $pacoteId || ! hash_equals($this->identidadeAncora($ancora), $vinculo['ancora_sha256'])) {
                throw new DiagnosticoLegadoException('Saída pertence a outro pacote/âncora ou é insegura.', 'PACOTE_DIVERGENTE');
            }
        }
        $caminhoAncora = $ancora.'/'.$pacoteId.'.json';
        if (! is_file($caminhoAncora) || is_link($caminhoAncora)) {
            throw new DiagnosticoLegadoException('Cabeça do diagnóstico ausente.', 'CUSTODIA_FALHA');
        }
        $statAncora = @lstat($caminhoAncora);
        if ($statAncora === false || (int) $statAncora['nlink'] !== 1) {
            throw new DiagnosticoLegadoException('Cabeça do diagnóstico insegura.', 'CUSTODIA_FALHA');
        }
        try {
            $leituraAncora = GuardaCaminhos::lerArquivoEstavel($caminhoAncora, 1024 * 1024);
        } catch (DiagnosticoLegadoException) {
            throw new DiagnosticoLegadoException('Cabeça do diagnóstico ilegível.', 'CUSTODIA_FALHA');
        }
        try {
            $cabeca = json_decode($leituraAncora['conteudo'], true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DiagnosticoLegadoException('Cabeça do diagnóstico inválida.', 'CUSTODIA_FALHA');
        }
        if (! is_array($cabeca) || ($cabeca['pacote_id'] ?? null) !== $pacoteId || ! is_int($cabeca['revisao'] ?? null) || $cabeca['revisao'] < 1 || ! is_string($cabeca['manifesto_relativo'] ?? null) || ! is_string($cabeca['manifesto_sha256'] ?? null) || preg_match('/^[0-9a-f]{64}$/', $cabeca['manifesto_sha256']) !== 1) {
            throw new DiagnosticoLegadoException('Cabeça do diagnóstico inválida.', 'CUSTODIA_FALHA');
        }
        $relEsperado = sprintf('geracoes/%04d/manifesto.json', $cabeca['revisao']);
        if ($cabeca['manifesto_relativo'] !== $relEsperado) {
            throw new DiagnosticoLegadoException('Referência de manifesto divergente.', 'CADEIA_CORROMPIDA');
        }
        $hashEsperado = $cabeca['manifesto_sha256'];
        $manifestoAtual = null;
        $conteudosAtuais = [];
        $revisao = (int) $cabeca['revisao'];
        for ($r = $revisao; $r >= 1; $r--) {
            $rel = sprintf('geracoes/%04d/manifesto.json', $r);
            $caminho = GuardaCaminhos::resolverRelativoSeguro($saida, $rel, true);
            try {
                $leituraManifesto = GuardaCaminhos::lerArquivoEstavel($caminho);
            } catch (DiagnosticoLegadoException) {
                throw new DiagnosticoLegadoException('Manifesto do diagnóstico ilegível.', 'CADEIA_CORROMPIDA');
            }
            $bytes = $leituraManifesto['conteudo'];
            if (! hash_equals($hashEsperado, $leituraManifesto['sha256'])) {
                throw new DiagnosticoLegadoException('Hash do manifesto diverge da cadeia.', 'CADEIA_CORROMPIDA');
            }
            try {
                $manifesto = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new DiagnosticoLegadoException('Manifesto do diagnóstico inválido.', 'MANIFESTO_INVALIDO');
            }
            if (! is_array($manifesto)) {
                throw new DiagnosticoLegadoException('Manifesto do diagnóstico inválido.', 'MANIFESTO_INVALIDO');
            }
            $this->validarManifesto($manifesto, true);
            if (($manifesto['revisao'] ?? null) !== $r || ($manifesto['pacote_id'] ?? null) !== $pacoteId) {
                throw new DiagnosticoLegadoException('Sequência do diagnóstico inválida.', 'CADEIA_CORROMPIDA');
            }
            if ($r > 1 && (! is_string($manifesto['anterior_hash'] ?? null) || preg_match('/^[0-9a-f]{64}$/', $manifesto['anterior_hash']) !== 1)) {
                throw new DiagnosticoLegadoException('Cadeia do diagnóstico sem elo anterior.', 'CADEIA_CORROMPIDA');
            }
            if ($r === 1 && ($manifesto['anterior_hash'] ?? null) !== null) {
                throw new DiagnosticoLegadoException('Primeira geração com elo anterior.', 'CADEIA_CORROMPIDA');
            }
            $dirGeracao = GuardaCaminhos::resolverRelativoSeguro($saida, 'geracoes/'.sprintf('%04d', $r), false);
            $conteudos = $this->conferirArtefatosNoDir($manifesto, $dirGeracao, sprintf('%04d', $r));
            $this->validarPendenciasConteudo($manifesto, (string) ($conteudos['pendencias'] ?? ''));
            if ($r === $revisao) {
                $manifestoAtual = $manifesto;
                $conteudosAtuais = $conteudos;
            }
            $hashEsperado = $manifesto['anterior_hash'] ?? null;
        }
        if ($manifestoAtual === null) {
            throw new DiagnosticoLegadoException('Cadeia do diagnóstico vazia.', 'CADEIA_CORROMPIDA');
        }
        if (($cabeca['anterior_hash'] ?? null) !== ($manifestoAtual['anterior_hash'] ?? null)) {
            throw new DiagnosticoLegadoException('Cabeça não corresponde ao manifesto confirmado.', 'CUSTODIA_FALHA');
        }

        return [
            'revisao' => $revisao,
            'manifesto_sha256' => (string) $cabeca['manifesto_sha256'],
            'manifesto' => $manifestoAtual,
            'artefatos_conteudo' => $conteudosAtuais,
        ];
    }

    /**
     * @param  array<string, mixed>  $manifesto
     */
    public function validarManifesto(array $manifesto, bool $permitirMapaNulo = true): void
    {
        $obrigatorios = ['schema_version', 'pacote_id', 'execucao_id', 'revisao', 'anterior_hash', 'criado_em', 'operador_ref', 'autorizacao_refs', 'inventario_versao', 'mapa_versao', 'regras_versao', 'parametros_hash', 'estado', 'artefatos', 'pendencias_ids', 'contagens_por_fonte'];
        foreach ($obrigatorios as $campo) {
            if (! array_key_exists($campo, $manifesto)) {
                throw new DiagnosticoLegadoException("Campo obrigatório ausente no manifesto: {$campo}.", 'MANIFESTO_INVALIDO');
            }
        }
        if (! is_string($manifesto['schema_version']) || $manifesto['schema_version'] !== '1.0.0') {
            throw new DiagnosticoLegadoException('Versão de schema do manifesto não suportada.', 'MANIFESTO_INVALIDO');
        }
        if (! is_string($manifesto['pacote_id']) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $manifesto['pacote_id']) !== 1 || ! is_string($manifesto['execucao_id']) || $manifesto['execucao_id'] === '' || ! is_string($manifesto['operador_ref']) || $manifesto['operador_ref'] === '') {
            throw new DiagnosticoLegadoException('Identificação do manifesto inválida.', 'MANIFESTO_INVALIDO');
        }
        if (! is_int($manifesto['revisao']) || $manifesto['revisao'] < 1 || ! is_string($manifesto['criado_em'])) {
            throw new DiagnosticoLegadoException('Revisão ou instante do manifesto inválido.', 'MANIFESTO_INVALIDO');
        }
        $anterior = $manifesto['anterior_hash'];
        if (($manifesto['revisao'] === 1 && $anterior !== null)
            || ($manifesto['revisao'] > 1 && (! is_string($anterior) || preg_match('/^[0-9a-f]{64}$/', $anterior) !== 1))
        ) {
            throw new DiagnosticoLegadoException('Encadeamento do manifesto inválido.', 'MANIFESTO_INVALIDO');
        }
        if (! is_string($manifesto['parametros_hash']) || preg_match('/^[0-9a-f]{64}$/', $manifesto['parametros_hash']) !== 1) {
            throw new DiagnosticoLegadoException('Hash de parâmetros inválido.', 'MANIFESTO_INVALIDO');
        }
        if (! is_string($manifesto['inventario_versao']) || $manifesto['inventario_versao'] === '') {
            throw new DiagnosticoLegadoException('Versão de inventário inválida.', 'MANIFESTO_INVALIDO');
        }
        foreach (['mapa_versao', 'regras_versao'] as $campoVersao) {
            $valor = $manifesto[$campoVersao];
            if ($valor !== null && (! is_string($valor) || $valor === '')) {
                throw new DiagnosticoLegadoException("Versão de {$campoVersao} inválida.", 'MANIFESTO_INVALIDO');
            }
            if (! $permitirMapaNulo && $valor === null) {
                throw new DiagnosticoLegadoException("Versão obrigatória ausente: {$campoVersao}.", 'MANIFESTO_INVALIDO');
            }
        }
        if (! in_array($manifesto['estado'], ['parcial', 'diagnostico_conferido'], true)) {
            throw new DiagnosticoLegadoException('Estado do diagnóstico inválido.', 'MANIFESTO_INVALIDO');
        }
        if (! is_array($manifesto['autorizacao_refs']) || $manifesto['autorizacao_refs'] === []) {
            throw new DiagnosticoLegadoException('Referências de autorização ausentes.', 'MANIFESTO_INVALIDO');
        }
        foreach ($manifesto['autorizacao_refs'] as $ref) {
            if (! is_string($ref) || $ref === '') {
                throw new DiagnosticoLegadoException('Referência de autorização inválida.', 'MANIFESTO_INVALIDO');
            }
        }
        if (! is_array($manifesto['artefatos']) || $manifesto['artefatos'] === []) {
            throw new DiagnosticoLegadoException('Artefatos do manifesto ausentes.', 'MANIFESTO_INVALIDO');
        }
        $ids = [];
        foreach ($manifesto['artefatos'] as $artefato) {
            if (! is_array($artefato) || ! is_string($artefato['id'] ?? null) || ! is_string($artefato['tipo'] ?? null) || ! is_string($artefato['localizador_relativo'] ?? null) || ! is_string($artefato['sha256'] ?? null) || ! is_int($artefato['bytes'] ?? null) || ! is_int($artefato['registros'] ?? null)) {
                throw new DiagnosticoLegadoException('Artefato do manifesto inválido.', 'MANIFESTO_INVALIDO');
            }
            if (isset($ids[$artefato['id']]) || preg_match('/^[0-9a-f]{64}$/', $artefato['sha256']) !== 1 || $artefato['bytes'] < 0 || $artefato['registros'] < 0) {
                throw new DiagnosticoLegadoException('Artefato do manifesto inválido.', 'MANIFESTO_INVALIDO');
            }
            $ids[$artefato['id']] = true;
            $loc = $artefato['localizador_relativo'];
            if (str_starts_with($loc, '/') || str_contains($loc, '..') || str_contains($loc, '\\') || preg_match('/[\x00-\x1F]/', $loc) === 1) {
                throw new DiagnosticoLegadoException('Localizador de artefato inválido.', 'MANIFESTO_INVALIDO');
            }
        }
        foreach (['inventario', 'pendencias', 'resumo', 'trilha'] as $obrigatorio) {
            if (! isset($ids[$obrigatorio])) {
                throw new DiagnosticoLegadoException('Artefato obrigatório ausente no manifesto.', 'MANIFESTO_INVALIDO');
            }
        }
        if (! is_array($manifesto['pendencias_ids'])) {
            throw new DiagnosticoLegadoException('Pendências do manifesto inválidas.', 'MANIFESTO_INVALIDO');
        }
        $pend = [];
        foreach ($manifesto['pendencias_ids'] as $pid) {
            if (! is_string($pid) || $pid === '' || isset($pend[$pid])) {
                throw new DiagnosticoLegadoException('Identificador de pendência inválido.', 'MANIFESTO_INVALIDO');
            }
            $pend[$pid] = true;
        }
        if (! is_array($manifesto['contagens_por_fonte'])) {
            throw new DiagnosticoLegadoException('Contagens do manifesto inválidas.', 'MANIFESTO_INVALIDO');
        }
        foreach ($manifesto['contagens_por_fonte'] as $contagem) {
            if (! is_array($contagem) || ! is_string($contagem['fonte_id'] ?? null) || ! is_string($contagem['cobertura'] ?? null)) {
                throw new DiagnosticoLegadoException('Contagem por fonte inválida.', 'MANIFESTO_INVALIDO');
            }
            foreach (['linhas_lidas', 'linhas_analisadas', 'linhas_com_erro', 'linhas_nao_analisadas', 'achados', 'decisoes', 'pendencias'] as $campo) {
                if (! is_int($contagem[$campo] ?? null) || $contagem[$campo] < 0) {
                    throw new DiagnosticoLegadoException('Contagem por fonte inválida.', 'MANIFESTO_INVALIDO');
                }
            }
            if ($contagem['linhas_lidas'] !== $contagem['linhas_analisadas'] + $contagem['linhas_nao_analisadas'] || $contagem['linhas_com_erro'] > $contagem['linhas_lidas'] || $contagem['linhas_com_erro'] > $contagem['linhas_nao_analisadas']) {
                throw new DiagnosticoLegadoException('Partição de contagens inválida.', 'MANIFESTO_INVALIDO');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $evento
     */
    public function registrarNegativa(string $dirAncora, string $pacoteId, array $evento): void
    {
        $this->anexarAuditoria($dirAncora, 'negativas.jsonl', '.lock-negativas', $evento);
    }

    /**
     * Evidência durável de leitura antes do acesso; falha aqui nega a leitura.
     *
     * @param  array<string, mixed>  $evento
     */
    public function registrarLeituraDuravel(string $dirAncora, string $pacoteId, array $evento): void
    {
        $this->anexarAuditoria($dirAncora, 'auditoria.jsonl', '.lock-auditoria', $evento);
    }

    /**
     * @param  array<string, mixed>  $evento
     */
    private function anexarAuditoria(string $dirAncora, string $arquivo, string $lock, array $evento): void
    {
        $ancora = GuardaCaminhos::criarRaizPrivada($dirAncora, 'âncora');
        $trava = $this->abrirTrava($ancora.'/'.$lock);
        try {
            $alvo = $ancora.'/'.$arquivo;
            if (is_link($alvo)) {
                throw new DiagnosticoLegadoException('Registro de auditoria inseguro.', 'CAMINHO_INSEGURO');
            }
            $existia = file_exists($alvo);
            $statAntes = null;
            if ($existia) {
                $statAntes = @lstat($alvo);
                if ($statAntes === false || ! is_file($alvo) || (int) $statAntes['nlink'] !== 1) {
                    throw new DiagnosticoLegadoException('Registro de auditoria inseguro.', 'CAMINHO_INSEGURO');
                }
            }
            $umaskAnterior = umask(0077);
            try {
                $fp = $existia ? @fopen($alvo, 'r+') : @fopen($alvo, 'xb');
            } finally {
                umask($umaskAnterior);
            }
            if ($fp === false) {
                throw new DiagnosticoLegadoException('Falha ao abrir registro de auditoria.', 'AUDITORIA_FALHA');
            }
            try {
                $statFp = fstat($fp);
                if ($statFp === false || (int) $statFp['nlink'] !== 1 || (($statFp['mode'] & 0170000) !== 0100000)) {
                    throw new DiagnosticoLegadoException('Registro de auditoria inseguro.', 'CAMINHO_INSEGURO');
                }
                if ($statAntes !== null && ($statAntes['dev'] !== $statFp['dev'] || $statAntes['ino'] !== $statFp['ino'])) {
                    throw new DiagnosticoLegadoException('Registro de auditoria alterado durante a abertura.', 'CAMINHO_INSEGURO');
                }
                $statDepois = @lstat($alvo);
                if ($statDepois === false || is_link($alvo) || $statDepois['dev'] !== $statFp['dev'] || $statDepois['ino'] !== $statFp['ino']) {
                    throw new DiagnosticoLegadoException('Registro de auditoria redirecionado durante a abertura.', 'CAMINHO_INSEGURO');
                }
                if (($statFp['mode'] & 0077) !== 0) {
                    throw new DiagnosticoLegadoException('Registro de auditoria com permissões excessivas.', 'CAMINHO_INSEGURO');
                }
                if ($existia && fseek($fp, 0, SEEK_END) !== 0) {
                    throw new DiagnosticoLegadoException('Falha ao posicionar registro de auditoria.', 'AUDITORIA_FALHA');
                }
                $linha = JsonCanonico::codificar(Redator::valor($evento))."\n";
                $escrito = fwrite($fp, $linha);
                if ($escrito === false || $escrito !== strlen($linha) || ! fflush($fp)) {
                    throw new DiagnosticoLegadoException('Falha ao persistir registro de auditoria.', 'AUDITORIA_FALHA');
                }
                if (function_exists('fsync')) {
                    @fsync($fp);
                }
            } finally {
                fclose($fp);
            }
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }

    /**
     * @return resource
     */
    private function abrirTrava(string $caminho)
    {
        if (is_link($caminho)) {
            throw new DiagnosticoLegadoException('Trava de custódia insegura.', 'CAMINHO_INSEGURO');
        }
        $statAntes = null;
        $fp = false;
        for ($tentativa = 0; $tentativa < 5; $tentativa++) {
            if (is_link($caminho)) {
                throw new DiagnosticoLegadoException('Trava de custódia insegura.', 'CAMINHO_INSEGURO');
            }
            $existia = file_exists($caminho);
            if ($existia) {
                $statAtual = @lstat($caminho);
                if ($statAtual === false || ! is_file($caminho) || (int) $statAtual['nlink'] !== 1) {
                    throw new DiagnosticoLegadoException('Trava de custódia insegura.', 'CAMINHO_INSEGURO');
                }
                $statAntes = $statAtual;
            }
            $umaskAnterior = umask(0077);
            try {
                $fp = $existia ? @fopen($caminho, 'r+') : @fopen($caminho, 'xb');
            } finally {
                umask($umaskAnterior);
            }
            if ($fp !== false) {
                break;
            }
            if (! $existia) {
                continue;
            }
        }
        if ($fp === false) {
            throw new DiagnosticoLegadoException('Não foi possível travar a custódia do pacote.', 'CUSTODIA_FALHA');
        }
        $statFp = fstat($fp);
        if ($statFp === false || (int) $statFp['nlink'] !== 1 || (($statFp['mode'] & 0170000) !== 0100000)
            || ($statAntes !== null && ($statAntes['dev'] !== $statFp['dev'] || $statAntes['ino'] !== $statFp['ino']))) {
            fclose($fp);
            throw new DiagnosticoLegadoException('Trava de custódia insegura.', 'CAMINHO_INSEGURO');
        }
        $statDepois = @lstat($caminho);
        if ($statDepois === false || is_link($caminho) || $statDepois['dev'] !== $statFp['dev'] || $statDepois['ino'] !== $statFp['ino']) {
            fclose($fp);
            throw new DiagnosticoLegadoException('Trava de custódia redirecionada durante a abertura.', 'CAMINHO_INSEGURO');
        }
        if (($statFp['mode'] & 0077) !== 0) {
            fclose($fp);
            throw new DiagnosticoLegadoException('Trava de custódia com permissões excessivas.', 'CAMINHO_INSEGURO');
        }
        if (! flock($fp, LOCK_EX)) {
            fclose($fp);
            throw new DiagnosticoLegadoException('Não foi possível travar a custódia do pacote.', 'CUSTODIA_FALHA');
        }

        return $fp;
    }

    private function identidadeAncora(string $ancora): string
    {
        $real = realpath($ancora);
        if ($real === false) {
            throw new DiagnosticoLegadoException('Âncora de custódia inválida.', 'CUSTODIA_FALHA');
        }

        return hash('sha256', $real);
    }

    /**
     * @return array{pacote_id: string, ancora_sha256: string}|null
     */
    private function lerVinculoPacote(string $saida): ?array
    {
        $arquivo = $saida.'/.pacote';
        try {
            $leitura = GuardaCaminhos::lerArquivoEstavel($arquivo, 4096);
        } catch (DiagnosticoLegadoException) {
            return null;
        }
        $dados = json_decode($leitura['conteudo'], true);
        if (! is_array($dados) || ! is_string($dados['pacote_id'] ?? null) || ! is_string($dados['ancora_sha256'] ?? null)) {
            return null;
        }

        return ['pacote_id' => $dados['pacote_id'], 'ancora_sha256' => $dados['ancora_sha256']];
    }

    private function fixarPacoteDaSaida(string $saida, string $pacoteId, string $ancora): void
    {
        $arquivo = $saida.'/.pacote';
        $ancoraId = $this->identidadeAncora($ancora);
        if (is_link($arquivo)) {
            throw new DiagnosticoLegadoException('Pacote da saída inseguro.', 'CAMINHO_INSEGURO');
        }
        if (file_exists($arquivo)) {
            $vinculo = $this->lerVinculoPacote($saida);
            if ($vinculo === null || $vinculo['pacote_id'] !== $pacoteId || ! hash_equals($ancoraId, $vinculo['ancora_sha256'])) {
                throw new DiagnosticoLegadoException('Saída pertence a outro pacote ou âncora.', 'PACOTE_DIVERGENTE');
            }

            return;
        }
        $conteudo = JsonCanonico::codificar(['ancora_sha256' => $ancoraId, 'pacote_id' => $pacoteId])."\n";
        GuardaCaminhos::escreverExclusivo($arquivo, $conteudo);
    }

    /**
     * @param  array<string, mixed>  $manifesto
     */
    private function validarPendenciasConteudo(array $manifesto, string $conteudo): void
    {
        $ids = [];
        foreach ($this->lerJsonlConteudo($conteudo) as $linha) {
            if (! is_string($linha['pendencia_id'] ?? null)) {
                throw new DiagnosticoLegadoException('Pendência sem identificador.', 'MANIFESTO_INVALIDO');
            }
            $ids[] = $linha['pendencia_id'];
        }
        sort($ids);
        $declaradas = $manifesto['pendencias_ids'];
        sort($declaradas);
        if ($ids !== $declaradas) {
            throw new DiagnosticoLegadoException('Pendências do manifesto divergem do artefato.', 'MANIFESTO_INVALIDO');
        }
    }

    /**
     * @param  array<string, mixed>  $manifesto
     * @return array<string, string>
     */
    private function conferirArtefatosNoDir(array $manifesto, string $dirConteudo, string $geracao): array
    {
        $conteudos = [];
        foreach ($manifesto['artefatos'] as $artefato) {
            $loc = (string) $artefato['localizador_relativo'];
            $nome = basename($loc);
            if ($nome === '' || $loc !== 'geracoes/'.$geracao.'/'.$nome) {
                throw new DiagnosticoLegadoException('Localizador de artefato inválido.', 'MANIFESTO_INVALIDO');
            }
            $caminho = GuardaCaminhos::resolverRelativoSeguro($dirConteudo, $nome, true);
            $stat = @lstat($caminho);
            if ($stat === false || ! is_file($caminho) || is_link($caminho) || (int) $stat['nlink'] !== 1) {
                throw new DiagnosticoLegadoException('Artefato de diagnóstico inseguro ou ausente.', 'MANIFESTO_INVALIDO');
            }
            try {
                $leitura = GuardaCaminhos::lerArquivoEstavel($caminho);
            } catch (DiagnosticoLegadoException) {
                throw new DiagnosticoLegadoException('Artefato de diagnóstico ilegível.', 'LEITURA_FALHA');
            }
            $conteudo = $leitura['conteudo'];
            if (! hash_equals((string) $artefato['sha256'], $leitura['sha256']) || (int) $artefato['bytes'] !== $leitura['bytes']) {
                throw new DiagnosticoLegadoException('Artefato de diagnóstico diverge do manifesto.', 'MANIFESTO_INVALIDO');
            }
            $registros = $this->contarRegistros($conteudo, (string) $artefato['tipo']);
            if ((int) $artefato['registros'] !== $registros) {
                throw new DiagnosticoLegadoException('Contagem de registros diverge do artefato.', 'MANIFESTO_INVALIDO');
            }
            if ($artefato['id'] === 'trilha') {
                (new TrilhaDiagnostico)->validarJsonl($conteudo);
            }
            $conteudos[(string) $artefato['id']] = $conteudo;
        }

        return $conteudos;
    }

    private function contarRegistros(string $conteudo, string $tipo): int
    {
        if ($tipo === 'jsonl' || $tipo === 'trilha') {
            $linhas = preg_split('/\r\n|\r|\n/', rtrim($conteudo, "\r\n"));

            return $linhas === false || $conteudo === '' ? 0 : count($linhas);
        }
        if ($tipo === 'csv_resumo') {
            $linhas = preg_split('/\r\n|\r|\n/', rtrim($conteudo, "\r\n"));

            return $linhas === false ? 0 : max(0, count($linhas) - 1);
        }

        return 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    /**
     * @return list<array<string, mixed>>
     */
    private function lerJsonlConteudo(string $conteudo): array
    {
        $saida = [];
        foreach (preg_split('/\r\n|\r|\n/', $conteudo) ?: [] as $linha) {
            if ($linha === '') {
                continue;
            }
            try {
                $item = json_decode($linha, true, 8, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new DiagnosticoLegadoException('Artefato JSONL inválido.', 'MANIFESTO_INVALIDO');
            }
            if (! is_array($item)) {
                throw new DiagnosticoLegadoException('Artefato JSONL inválido.', 'MANIFESTO_INVALIDO');
            }
            $saida[] = $item;
        }

        return $saida;
    }

    private function removerDiretorio(string $dir): void
    {
        if (! is_dir($dir) || is_link($dir)) {
            return;
        }
        $itens = scandir($dir);
        if ($itens === false) {
            return;
        }
        foreach ($itens as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $caminho = $dir.'/'.$item;
            if (is_dir($caminho) && ! is_link($caminho)) {
                $this->removerDiretorio($caminho);
            } else {
                @unlink($caminho);
            }
        }
        @rmdir($dir);
    }
}
