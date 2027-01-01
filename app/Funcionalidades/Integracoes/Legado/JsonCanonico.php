<?php

namespace App\Funcionalidades\Integracoes\Legado;

use JsonException;

final class JsonCanonico
{
    public static function codificar(mixed $valor): string
    {
        $normalizado = self::normalizar($valor);

        try {
            return json_encode($normalizado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DiagnosticoLegadoException('Não foi possível serializar o registro de diagnóstico.', 'JSON_INVALIDO');
        }
    }

    public static function hash(mixed $valor): string
    {
        return hash('sha256', self::codificar($valor));
    }

    private static function normalizar(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }
        if (! array_is_list($valor)) {
            ksort($valor);
        }

        return array_map(self::normalizar(...), $valor);
    }
}
