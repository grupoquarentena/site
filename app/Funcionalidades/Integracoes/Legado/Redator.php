<?php

namespace App\Funcionalidades\Integracoes\Legado;

final class Redator
{
    private const CAMPO_SENSIVEL = '/^(?:senha|password|passwd|token|secret|segredo|credencial|api[_-]?key|apikey|authorization|chave_privada|private_key)$/iu';

    private const PADROES = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s',
        '/\b(?:sk|pk|rk|ghp|gho|ghu|ghs|github_pat|xox[baprs])[-_][A-Za-z0-9_-]{8,}\b/',
        '/\bAIza[0-9A-Za-z_-]{16,}\b/',
        '/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i',
        '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{5,}\b/',
        '/((?:senha|password|passwd|token|secret|segredo|api[_-]?key|chave)[\"\']?\s*[:=]\s*[\"\']?)([^\"\'\s;,&]+)/iu',
        '/([?&](?:token|key|api_key|access_token|secret|senha|password)=)[^&\s#]+/iu',
        '#(https?://)([^/\s:@]+):([^/\s@]+)@#iu',
        '/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/iu',
        '/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/',
        '/\b\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}\b/',
        '/(?<!\d)(?:\+?55\s*)?\(?\d{2}\)?\s*9?\d{4}[\s-]?\d{4}(?!\d)/u',
        '/\b\d{5}-\d{3}\b/',
        '/(?<!\d)\d{11}(?!\d)/',
        '/(?<!\d)\d{14}(?!\d)/',
    ];

    public static function texto(string $valor): string
    {
        foreach (self::PADROES as $padrao) {
            $substituido = preg_replace_callback($padrao, static function (array $m): string {
                if (str_contains($m[0], '?') || str_contains($m[0], '&') || str_contains($m[0], '=')) {
                    return ($m[1] ?? '').'[REDIGIDO]';
                }
                if (preg_match('#^https?://#i', $m[0]) === 1) {
                    return ($m[1] ?? 'https://').'[REDIGIDO]@';
                }
                if (isset($m[2])) {
                    return $m[1].'[REDIGIDO]';
                }

                return '[REDIGIDO]';
            }, $valor);
            if ($substituido !== null) {
                $valor = $substituido;
            }
        }

        return $valor;
    }

    public static function valor(mixed $valor, ?string $chave = null): mixed
    {
        if ($chave !== null && preg_match(self::CAMPO_SENSIVEL, $chave) === 1) {
            return '[REDIGIDO]';
        }
        if (is_array($valor)) {
            $saida = [];
            foreach ($valor as $k => $v) {
                $chave = is_string($k) ? self::texto($k) : $k;
                $saida[$chave] = self::valor($v, is_string($k) ? $k : null);
            }

            return $saida;
        }
        if (is_string($valor)) {
            return self::texto($valor);
        }
        if (is_int($valor) || is_float($valor)) {
            $texto = (string) $valor;
            $redigido = self::texto($texto);

            return $redigido !== $texto ? $redigido : $valor;
        }

        return $valor;
    }
}
