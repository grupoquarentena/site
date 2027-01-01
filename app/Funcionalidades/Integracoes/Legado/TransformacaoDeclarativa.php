<?php

namespace App\Funcionalidades\Integracoes\Legado;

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

        return [
            'regra_id' => $regraId,
            'versao' => self::VERSAO,
            'parametros' => $parametros,
            'exemplo_entrada' => self::REGRAS[$regraId]['exemplo_entrada'],
            'exemplo_saida' => self::REGRAS[$regraId]['exemplo_saida'],
        ];
    }
}
