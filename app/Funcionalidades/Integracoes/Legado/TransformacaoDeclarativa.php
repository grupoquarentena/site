<?php

namespace App\Funcionalidades\Integracoes\Legado;

use Carbon\CarbonImmutable;

final class TransformacaoDeclarativa
{
    public const VERSAO = '1.0.0';

    /** @var array<string, array{exemplo_entrada: mixed, exemplo_saida: mixed, parametros: array<string, array{tipo: string, minimo?: int, maximo?: int}>}> */
    private const REGRAS = [
        'identidade' => [
            'exemplo_entrada' => 'abc',
            'exemplo_saida' => 'abc',
            'parametros' => [],
        ],
        'texto_aparado' => [
            'exemplo_entrada' => '  Lia  ',
            'exemplo_saida' => 'Lia',
            'parametros' => ['tamanho_max' => ['tipo' => 'inteiro', 'minimo' => 1, 'maximo' => 10000]],
        ],
        'data_civil_bahia' => [
            'exemplo_entrada' => '2027-01-01',
            'exemplo_saida' => '2027-01-01T03:00:00Z',
            'parametros' => [],
        ],
        'decimal_ponto_virgula' => [
            'exemplo_entrada' => '12,50',
            'exemplo_saida' => '12.50',
            'parametros' => [],
        ],
        'inteiro_sinal' => [
            'exemplo_entrada' => '-3',
            'exemplo_saida' => -3,
            'parametros' => [],
        ],
        'booleano_sn' => [
            'exemplo_entrada' => 'S',
            'exemplo_saida' => true,
            'parametros' => [],
        ],
        'soma_simples' => [
            'exemplo_entrada' => '2+3',
            'exemplo_saida' => 5,
            'parametros' => [],
        ],
        'nulo_para_zero' => [
            'exemplo_entrada' => null,
            'exemplo_saida' => 0,
            'parametros' => [],
        ],
    ];

    /** @return list<string> */
    public function catalogo(): array
    {
        return array_keys(self::REGRAS);
    }

    /**
     * Valida somente o catálogo fechado; nunca aceita expressão, PHP, SQL, shell ou caminho.
     *
     * @return array{regra_id: string, versao: string, parametros: array<string, mixed>, exemplo_entrada: mixed, exemplo_saida: mixed}
     */
    public function validar(mixed $transformacao): array
    {
        if (! is_array($transformacao) || array_is_list($transformacao)) {
            throw new DiagnosticoLegadoException('Transformação declarativa inválida.', 'TRANSFORMACAO_INVALIDA');
        }
        $permitidas = ['regra_id', 'versao', 'parametros'];
        foreach (array_keys($transformacao) as $chave) {
            if (! is_string($chave) || ! in_array($chave, $permitidas, true)) {
                throw new DiagnosticoLegadoException('Transformação contém campo não permitido.', 'TRANSFORMACAO_INVALIDA');
            }
        }
        $regraId = $transformacao['regra_id'] ?? null;
        if (! is_string($regraId) || ! isset(self::REGRAS[$regraId])) {
            throw new DiagnosticoLegadoException('Regra de transformação fora do catálogo fechado.', 'TRANSFORMACAO_INVALIDA');
        }
        if (($transformacao['versao'] ?? null) !== self::VERSAO) {
            throw new DiagnosticoLegadoException('Versão de regra de transformação não homologada.', 'TRANSFORMACAO_INVALIDA');
        }
        $parametros = $transformacao['parametros'] ?? [];
        if (! is_array($parametros) || array_is_list($parametros) && $parametros !== []) {
            throw new DiagnosticoLegadoException('Parâmetros de transformação inválidos.', 'TRANSFORMACAO_INVALIDA');
        }
        $esquema = self::REGRAS[$regraId]['parametros'];
        foreach (array_keys($parametros) as $chave) {
            if (! is_string($chave) || ! isset($esquema[$chave])) {
                throw new DiagnosticoLegadoException('Parâmetro de transformação não permitido.', 'TRANSFORMACAO_INVALIDA');
            }
        }
        foreach ($parametros as $chave => $valor) {
            $def = $esquema[$chave];
            if (! is_int($valor) || $valor < $def['minimo'] || $valor > $def['maximo']) {
                throw new DiagnosticoLegadoException('Parâmetro de transformação fora do tipo/limite.', 'TRANSFORMACAO_INVALIDA');
            }
        }

        $exemploEntrada = self::REGRAS[$regraId]['exemplo_entrada'];
        $exemploSaida = self::REGRAS[$regraId]['exemplo_saida'];
        if ($regraId === 'texto_aparado') {
            $maximo = is_int($parametros['tamanho_max'] ?? null) ? $parametros['tamanho_max'] : 10000;
            $exemploSaida = mb_substr(trim('  Lia  '), 0, $maximo);
        }

        return [
            'regra_id' => $regraId,
            'versao' => self::VERSAO,
            'parametros' => $parametros,
            'exemplo_entrada' => $exemploEntrada,
            'exemplo_saida' => $exemploSaida,
        ];
    }

    /**
     * Aplica somente regras do catálogo fechado a um exemplo sintético (sem avaliar expressão livre).
     *
     * @param  array{regra_id: string, versao: string, parametros: array<string, mixed>, exemplo_entrada: mixed, exemplo_saida: mixed}  $transformacao
     */
    public function aplicar(array $transformacao, mixed $entrada): mixed
    {
        $norm = $this->validar([
            'regra_id' => $transformacao['regra_id'],
            'versao' => $transformacao['versao'],
            'parametros' => $transformacao['parametros'],
        ]);

        return match ($norm['regra_id']) {
            'identidade' => is_string($entrada) ? $entrada : throw new DiagnosticoLegadoException('Entrada incompatível com identidade.', 'TRANSFORMACAO_INVALIDA'),
            'texto_aparado' => is_string($entrada) ? mb_substr(trim($entrada), 0, is_int($norm['parametros']['tamanho_max'] ?? null) ? $norm['parametros']['tamanho_max'] : 10000) : throw new DiagnosticoLegadoException('Entrada incompatível com texto_aparado.', 'TRANSFORMACAO_INVALIDA'),
            'data_civil_bahia' => $this->dataCivilBahia($entrada),
            'decimal_ponto_virgula' => is_string($entrada) && preg_match('/^-?\d+,\d+$/', $entrada) === 1 ? str_replace(',', '.', $entrada) : throw new DiagnosticoLegadoException('Entrada incompatível com decimal_ponto_virgula.', 'TRANSFORMACAO_INVALIDA'),
            'inteiro_sinal' => is_string($entrada) && preg_match('/^-?\d+$/', $entrada) === 1 && strlen(ltrim($entrada, '-')) <= 9 ? (int) $entrada : throw new DiagnosticoLegadoException('Entrada incompatível com inteiro_sinal.', 'TRANSFORMACAO_INVALIDA'),
            'booleano_sn' => $entrada === 'S' ? true : ($entrada === 'N' ? false : throw new DiagnosticoLegadoException('Entrada incompatível com booleano_sn.', 'TRANSFORMACAO_INVALIDA')),
            'soma_simples' => is_string($entrada) && preg_match('/^(-?\d+)\+(\d+)$/', $entrada, $m) === 1 && strlen(ltrim($m[1], '-')) <= 9 && strlen($m[2]) <= 9 ? ((int) $m[1] + (int) $m[2]) : throw new DiagnosticoLegadoException('Entrada incompatível com soma_simples.', 'TRANSFORMACAO_INVALIDA'),
            'nulo_para_zero' => $entrada === null ? 0 : $entrada,
            default => throw new DiagnosticoLegadoException('Regra desconhecida.', 'TRANSFORMACAO_INVALIDA'),
        };
    }

    private function dataCivilBahia(mixed $entrada): string
    {
        if (! is_string($entrada) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $entrada) !== 1) {
            throw new DiagnosticoLegadoException('Entrada incompatível com data_civil_bahia.', 'TRANSFORMACAO_INVALIDA');
        }
        $d = CarbonImmutable::createFromFormat('!Y-m-d', $entrada, 'America/Bahia');
        if (! $d instanceof CarbonImmutable || $d->format('Y-m-d') !== $entrada) {
            throw new DiagnosticoLegadoException('Data civil inválida.', 'TRANSFORMACAO_INVALIDA');
        }

        return $d->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z');
    }
}
