<?php

namespace App\Funcionalidades\Identidade;

/** Contrato de verificação de fatores: só verificadores (HMAC) são persistidos; nunca o fator em si. */
class VerificarFatores
{
    public function hash(string $fator): string
    {
        $chave = (string) config('identidade.estado_chave');
        if ($chave === '') {
            $chave = (string) config('app.key');
        }

        return hash_hmac('sha256', $fator, $chave);
    }

    public function verificar(string $verificadorArmazenado, string $fatorFornecido): bool
    {
        if (trim($fatorFornecido) === '' || $verificadorArmazenado === '') {
            return false;
        }

        return hash_equals($verificadorArmazenado, $this->hash($fatorFornecido));
    }
}
