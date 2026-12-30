<?php

namespace App\Funcionalidades\Identidade;

class NomeBusca
{
    /** Normaliza nome para busca: NFKD sem diacríticos, colapso de espaços e casefold (não é chave de identidade). */
    public static function normalizar(string $nome): string
    {
        $texto = trim($nome);
        if (class_exists(\Normalizer::class)) {
            $decomposto = \Normalizer::normalize($texto, \Normalizer::FORM_D);
            if (is_string($decomposto)) {
                $texto = $decomposto;
            }
        }
        $texto = preg_replace('/\p{Mn}+/u', '', $texto) ?? $texto;
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return mb_convert_case($texto, MB_CASE_FOLD, 'UTF-8');
    }
}
