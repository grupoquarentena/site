<?php

namespace App\Funcionalidades\Integracoes\Legado;

use JsonException;
use Throwable;

class LeitorSnapshot
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, int>  $limites
     * @return array<string, mixed>
     */
    public function lerArquivo(string $caminhoReal, string $relativo, array $meta, array $limites, string $ref): array
    {
        $formato = strtolower(trim((string) ($meta['formato'] ?? pathinfo($relativo, PATHINFO_EXTENSION))));
        $encoding = strtoupper(trim((string) ($meta['encoding'] ?? 'UTF-8')));
        $resultado = [
            'status' => 'erro',
            'snapshot_sha256' => null,
            'bytes' => null,
            'formato' => $formato === '' ? 'desconhecido' : $formato,
            'encoding' => $encoding,
            'dialeto_csv' => null,
            'linhas_lidas' => 0,
            'linhas_analisadas' => 0,
            'linhas_com_erro' => 0,
            'linhas_nao_analisadas' => 0,
            'colunas' => [],
            'formulas' => [],
            'erros' => [],
            'cobertura' => 'nao_analisada',
            'truncado' => false,
        ];

        if (! is_file($caminhoReal) || is_link($caminhoReal)) {
            return $this->erro($resultado, 'LEITURA_FALHA', null, $ref);
        }
        $tamanho = filesize($caminhoReal);
        if ($tamanho === false) {
            return $this->erro($resultado, 'LEITURA_FALHA', null, $ref);
        }
        $resultado['bytes'] = $tamanho;
        $hash = hash_file('sha256', $caminhoReal);
        $resultado['snapshot_sha256'] = $hash === false ? null : $hash;

        if (! in_array($formato, (array) config('legado.formatos', []), true)) {
            return $this->erro($resultado, 'FORMATO_NAO_HOMOLOGADO', null, $ref);
        }
        if ($encoding !== 'UTF-8') {
            return $this->erro($resultado, 'ENCODING_NAO_SUPORTADO', null, $ref);
        }
        if ($tamanho > (int) ($limites['bytes_arquivo'] ?? 0)) {
            return $this->erro($resultado, 'LIMITE_BYTES_EXCEDIDO', null, $ref);
        }
        $conteudo = file_get_contents($caminhoReal);
        if ($conteudo === false) {
            return $this->erro($resultado, 'LEITURA_FALHA', null, $ref);
        }
        if (str_starts_with($conteudo, "\xFF\xFE") || str_starts_with($conteudo, "\xFE\xFF")) {
            return $this->erro($resultado, 'ENCODING_NAO_SUPORTADO', null, $ref);
        }
        if (str_contains($conteudo, "\0") || ! mb_check_encoding($conteudo, 'UTF-8')) {
            return $this->erro($resultado, 'BYTES_INVALIDOS', null, $ref);
        }
        if (str_starts_with($conteudo, "\xEF\xBB\xBF")) {
            $conteudo = substr($conteudo, 3);
        }

        try {
            return match ($formato) {
                'csv' => $this->lerCsv($conteudo, $meta, $limites, $ref, $resultado),
                'json' => $this->lerJson($conteudo, $limites, $ref, $resultado),
                'txt' => $this->lerTexto($conteudo, $limites, $ref, $resultado),
                default => $this->erro($resultado, 'FORMATO_NAO_HOMOLOGADO', null, $ref),
            };
        } catch (Throwable) {
            return $this->erro($resultado, 'CONTEUDO_INVALIDO', null, $ref);
        }
    }

    /**
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function erro(array $resultado, string $codigo, ?int $linha, string $ref): array
    {
        $resultado['status'] = 'erro';
        $resultado['erros'][] = ['codigo' => $codigo, 'linha' => $linha, 'ref' => $ref];
        $resultado['cobertura'] = 'nao_analisada';

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, int>  $limites
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function lerCsv(string $conteudo, array $meta, array $limites, string $ref, array $resultado): array
    {
        $dialeto = $meta['dialeto_csv'] ?? null;
        if (! is_array($dialeto)
            || ! in_array($dialeto['delimitador'] ?? null, [',', ';'], true)
            || ($dialeto['aspas'] ?? null) !== '"'
            || ! in_array($dialeto['escape'] ?? null, ['"', '\\'], true)
            || ! is_bool($dialeto['cabecalho'] ?? null)
        ) {
            return $this->erro($resultado, 'DIALETO_NAO_DECLARADO', null, $ref);
        }
        $resultado['dialeto_csv'] = [
            'delimitador' => $dialeto['delimitador'],
            'aspas' => '"',
            'escape' => $dialeto['escape'],
            'cabecalho' => $dialeto['cabecalho'],
        ];
        $delim = (string) $dialeto['delimitador'];
        $escape = (string) $dialeto['escape'];
        $temCabecalho = (bool) $dialeto['cabecalho'];
        $maxLinha = (int) ($limites['bytes_linha'] ?? 65536);
        $maxCelula = (int) ($limites['bytes_celula'] ?? 8192);
        $maxLinhas = (int) ($limites['linhas'] ?? 10000);

        $tamanho = strlen($conteudo);
        $i = 0;
        $linhaFisica = 1;
        $linhaInicio = 1;
        $campos = [];
        $campo = '';
        $emAspas = false;
        $fechado = false;
        $linhaBytes = 0;
        $linhaConteudo = false;
        $linhaErro = null;
        $rows = [];
        $erros = [];
        $truncadoAspas = false;

        while ($i < $tamanho) {
            $c = $conteudo[$i];
            $prox = $i + 1 < $tamanho ? $conteudo[$i + 1] : '';
            $i++;
            $linhaBytes++;

            if ($emAspas) {
                if ($c === '"') {
                    if ($escape === '"' && $prox === '"') {
                        $campo .= '"';
                        $i++;
                        $linhaBytes++;

                        continue;
                    }
                    $emAspas = false;
                    $fechado = true;

                    continue;
                }
                if ($c === "\r" && $prox === "\n") {
                    $campo .= "\r\n";
                    $i++;
                    $linhaBytes++;
                    $linhaFisica++;

                    continue;
                }
                if ($c === "\n" || $c === "\r") {
                    $campo .= $c;
                    $linhaFisica++;

                    continue;
                }
                $campo .= $c;
                if (strlen($campo) > $maxCelula && $linhaErro === null) {
                    $linhaErro = 'LIMITE_CELULA_EXCEDIDO';
                }

                continue;
            }

            if ($c === '"') {
                if ($campo === '' && ! $fechado) {
                    $emAspas = true;
                    $linhaConteudo = true;

                    continue;
                }
                if ($fechado) {
                    $linhaErro ??= 'CARACTERE_APOS_ASPAS';
                    $campo .= $c;

                    continue;
                }
                $linhaErro ??= 'ASPAS_INVALIDA';
                $campo .= $c;
                $linhaConteudo = true;

                continue;
            }
            if ($c === $delim) {
                $linhaConteudo = true;
                if (strlen($campo) > $maxCelula && $linhaErro === null) {
                    $linhaErro = 'LIMITE_CELULA_EXCEDIDO';
                }
                $this->finalizarCampo($campos, $campo, $emAspas, $fechado);

                continue;
            }
            if ($c === "\r" || $c === "\n") {
                if ($c === "\r" && $prox === "\n") {
                    $i++;
                    $linhaBytes++;
                }
                $linhaFisica++;
                $this->finalizarLinha($rows, $campos, $campo, $emAspas, $fechado, $linhaBytes, $linhaConteudo, $linhaErro, $linhaInicio, $linhaFisica, $maxLinha);

                continue;
            }
            $campo .= $c;
            $linhaConteudo = true;
            if (strlen($campo) > $maxCelula && $linhaErro === null) {
                $linhaErro = 'LIMITE_CELULA_EXCEDIDO';
            }
        }

        if ($emAspas) {
            $truncadoAspas = true;
            $erros[] = ['codigo' => 'ASPAS_NAO_FECHADAS', 'linha' => $linhaInicio, 'ref' => $ref];
        } else {
            $this->finalizarLinha($rows, $campos, $campo, $emAspas, $fechado, $linhaBytes, $linhaConteudo, $linhaErro, $linhaInicio, $linhaFisica, $maxLinha);
        }

        if ($rows === [] && ! $truncadoAspas) {
            return $this->erro($resultado, 'CSV_VAZIO', null, $ref);
        }

        $colunas = [];
        $inicioDados = 0;
        $headerRow = $rows[0] ?? null;
        if ($temCabecalho) {
            if ($headerRow === null || $headerRow['erro'] !== null) {
                if ($headerRow === null) {
                    $erros[] = ['codigo' => 'CABECALHO_AUSENTE', 'linha' => null, 'ref' => $ref];
                }
                $headerErro = true;
                $inicioDados = count($rows);
            } else {
                $headerErro = false;
                foreach ($headerRow['campos'] as $idx => $nome) {
                    $colunas[] = ['indice' => $idx, 'nome' => (string) $nome];
                    if (trim((string) $nome) === '') {
                        $erros[] = ['codigo' => 'CABECALHO_VAZIO', 'linha' => (int) $headerRow['linha'], 'ref' => $ref];
                    }
                }
                $inicioDados = 1;
            }
        } else {
            $headerErro = false;
            $largura = count($rows[0]['campos'] ?? []);
            for ($c = 0; $c < $largura; $c++) {
                $colunas[] = ['indice' => $c, 'nome' => 'coluna_'.($c + 1)];
            }
        }

        $resultado['colunas'] = $colunas;
        $larguraEsperada = count($colunas);
        $analisadas = 0;
        $comErro = 0;
        $naoAnalisadas = $headerErro ? count($rows) : 0;
        $lidas = 0;
        $formulas = [];
        $limiteExcedido = false;
        if ($headerErro) {
            $erros[] = ['codigo' => 'CABECALHO_INVALIDO', 'linha' => $headerRow['linha'] ?? null, 'ref' => $ref];
        }

        foreach ($rows as $indice => $row) {
            if ($temCabecalho && $indice === 0) {
                continue;
            }
            $lidas++;
            if ($headerErro) {
                $comErro++;

                continue;
            }
            if ($lidas > $maxLinhas) {
                $limiteExcedido = true;
                $naoAnalisadas++;

                continue;
            }
            if ($row['erro'] !== null) {
                $erros[] = ['codigo' => $row['erro'], 'linha' => $row['linha'], 'ref' => $ref];
                $comErro++;
                $naoAnalisadas++;

                continue;
            }
            if (count($row['campos']) !== $larguraEsperada) {
                $erros[] = ['codigo' => 'LARGURA_IRREGULAR', 'linha' => $row['linha'], 'ref' => $ref];
                $comErro++;
                $naoAnalisadas++;

                continue;
            }
            $celulaGrande = false;
            foreach ($row['campos'] as $campoIdx => $valor) {
                if (strlen((string) $valor) > $maxCelula) {
                    $celulaGrande = true;
                    $erros[] = ['codigo' => 'LIMITE_CELULA_EXCEDIDO', 'linha' => $row['linha'], 'ref' => $ref];
                    break;
                }
                if (preg_match('/^\s*=/', (string) $valor) === 1) {
                    $formulas[] = [
                        'localizador' => 'linha:'.$row['linha'].';coluna:'.$campoIdx,
                        'expressao' => Redator::texto((string) $valor),
                    ];
                }
            }
            if ($celulaGrande) {
                $comErro++;
                $naoAnalisadas++;

                continue;
            }
            $analisadas++;
        }
        if ($limiteExcedido) {
            $erros[] = ['codigo' => 'LIMITE_LINHAS_EXCEDIDO', 'linha' => null, 'ref' => $ref];
        }
        if ($truncadoAspas) {
            $lidas = max($lidas, $analisadas + $naoAnalisadas + 1);
            $naoAnalisadas++;
            $comErro++;
        }

        if ($analisadas + $naoAnalisadas !== $lidas) {
            $naoAnalisadas = max(0, $lidas - $analisadas);
        }
        $comErro = min($comErro, $naoAnalisadas);
        $resultado['linhas_lidas'] = $lidas;
        $resultado['linhas_analisadas'] = $analisadas;
        $resultado['linhas_com_erro'] = $comErro;
        $resultado['linhas_nao_analisadas'] = $naoAnalisadas;
        $resultado['formulas'] = $formulas;
        $resultado['erros'] = array_merge((array) $resultado['erros'], $erros);
        $resultado['truncado'] = $truncadoAspas || $limiteExcedido;
        $resultado['status'] = $resultado['erros'] === [] ? 'lido' : 'parcial';
        $resultado['cobertura'] = $resultado['erros'] === [] ? 'completa' : 'parcial';

        return $resultado;
    }

    /** @param list<string> $campos */
    private function finalizarCampo(array &$campos, string &$campo, bool &$emAspas, bool &$fechado): void
    {
        $campos[] = $campo;
        $campo = '';
        $emAspas = false;
        $fechado = false;
    }

    /**
     * @param  list<array{campos: list<string>, linha: int, erro: string|null}>  $rows
     */
    private function finalizarLinha(array &$rows, array &$campos, string &$campo, bool &$emAspas, bool &$fechado, int &$linhaBytes, bool &$linhaConteudo, ?string &$linhaErro, int &$linhaInicio, int $linhaFisica, int $maxLinha): void
    {
        if (! $linhaConteudo && $campos === [] && $campo === '' && ! $emAspas) {
            $linhaInicio = $linhaFisica;

            return;
        }
        $this->finalizarCampo($campos, $campo, $emAspas, $fechado);
        if ($linhaBytes > $maxLinha && $linhaErro === null) {
            $linhaErro = 'LIMITE_LINHA_EXCEDIDO';
        }
        $rows[] = ['campos' => $campos, 'linha' => $linhaInicio, 'erro' => $linhaErro];
        $campos = [];
        $campo = '';
        $emAspas = false;
        $fechado = false;
        $linhaBytes = 0;
        $linhaConteudo = false;
        $linhaErro = null;
        $linhaInicio = $linhaFisica;
    }

    /**
     * @param  array<string, int>  $limites
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function lerJson(string $conteudo, array $limites, string $ref, array $resultado): array
    {
        $profundidade = max(1, (int) ($limites['profundidade_json'] ?? 6));
        try {
            $dados = json_decode($conteudo, true, $profundidade, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->erro($resultado, 'JSON_INVALIDO', null, $ref);
        }

        $linhas = [];
        if (is_array($dados) && array_is_list($dados)) {
            foreach ($dados as $indice => $linha) {
                $linhas[] = ['linha' => $indice + 1, 'valor' => $linha];
            }
        } else {
            $resultado['colunas'] = [];
            if (is_array($dados)) {
                foreach (array_keys($dados) as $chave) {
                    $resultado['colunas'][] = ['indice' => count($resultado['colunas']), 'nome' => (string) $chave];
                }
            }
            $resultado['status'] = 'lido';
            $resultado['cobertura'] = 'completa';

            return $resultado;
        }

        $maxLinhas = (int) ($limites['linhas'] ?? 10000);
        $colunas = [];
        $analisadas = 0;
        $comErro = 0;
        $naoAnalisadas = 0;
        $erros = [];
        $formulas = [];
        $limiteExcedido = false;
        foreach ($linhas as $item) {
            $indice = (int) $item['linha'];
            $valor = $item['valor'];
            if (! is_array($valor) || array_is_list($valor)) {
                $comErro++;
                $naoAnalisadas++;
                $erros[] = ['codigo' => 'LINHA_NAO_OBJETO', 'linha' => $indice, 'ref' => $ref];

                continue;
            }
            if ($indice > $maxLinhas) {
                $limiteExcedido = true;
                $naoAnalisadas++;

                continue;
            }
            foreach (array_keys($valor) as $chave) {
                $nome = (string) $chave;
                if (! in_array($nome, array_column($colunas, 'nome'), true)) {
                    $colunas[] = ['indice' => count($colunas), 'nome' => $nome];
                }
            }
            foreach ($valor as $campoIdx => $celula) {
                if (is_string($celula) && preg_match('/^\s*=/', $celula) === 1) {
                    $formulas[] = [
                        'localizador' => 'linha:'.$indice.';campo:'.$campoIdx,
                        'expressao' => Redator::texto($celula),
                    ];
                }
            }
            $analisadas++;
        }
        if ($limiteExcedido) {
            $erros[] = ['codigo' => 'LIMITE_LINHAS_EXCEDIDO', 'linha' => null, 'ref' => $ref];
        }
        $resultado['colunas'] = $colunas;
        $resultado['linhas_lidas'] = count($linhas);
        $resultado['linhas_analisadas'] = $analisadas;
        $resultado['linhas_com_erro'] = $comErro;
        $resultado['linhas_nao_analisadas'] = $naoAnalisadas;
        $resultado['formulas'] = $formulas;
        $resultado['erros'] = array_merge((array) $resultado['erros'], $erros);
        $resultado['truncado'] = $limiteExcedido;
        $resultado['status'] = $erros === [] ? 'lido' : 'parcial';
        $resultado['cobertura'] = $erros === [] ? 'completa' : 'parcial';

        return $resultado;
    }

    /**
     * @param  array<string, int>  $limites
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function lerTexto(string $conteudo, array $limites, string $ref, array $resultado): array
    {
        $linhas = preg_split('/\r\n|\r|\n/', rtrim($conteudo, "\r\n"));
        if ($linhas === false) {
            return $this->erro($resultado, 'CONTEUDO_INVALIDO', null, $ref);
        }
        $total = $conteudo === '' ? 0 : count($linhas);
        $maxLinhas = (int) ($limites['linhas'] ?? 10000);
        $maxLinha = (int) ($limites['bytes_linha'] ?? 65536);
        $analisadas = 0;
        $comErro = 0;
        $naoAnalisadas = 0;
        $erros = [];
        $truncado = false;
        foreach ($linhas as $indice => $linha) {
            if ($indice + 1 > $maxLinhas) {
                $truncado = true;
                $naoAnalisadas++;

                continue;
            }
            if (strlen((string) $linha) > $maxLinha) {
                $comErro++;
                $naoAnalisadas++;
                $erros[] = ['codigo' => 'LIMITE_LINHA_EXCEDIDO', 'linha' => $indice + 1, 'ref' => $ref];

                continue;
            }
            $analisadas++;
        }
        if ($truncado) {
            $erros[] = ['codigo' => 'LIMITE_LINHAS_EXCEDIDO', 'linha' => null, 'ref' => $ref];
        }
        $resultado['linhas_lidas'] = $total;
        $resultado['linhas_analisadas'] = $analisadas;
        $resultado['linhas_com_erro'] = $comErro;
        $resultado['linhas_nao_analisadas'] = $naoAnalisadas;
        $resultado['erros'] = array_merge((array) $resultado['erros'], $erros);
        $resultado['truncado'] = $truncado;
        $resultado['status'] = $erros === [] ? 'lido' : 'parcial';
        $resultado['cobertura'] = $erros === [] ? 'completa' : 'parcial';

        return $resultado;
    }
}
