<?php

namespace App\Funcionalidades\Comunicacao;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

class EnviarEmail
{
    public function enviar(string $destinatario, Mailable $mensagem): void
    {
        if (filter_var($destinatario, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Endereço de e-mail inválido.');
        }
        // Credenciais e links de recuperação nunca podem ir para log/array: falha fechada fora de testes.
        $transporte = (string) config('mail.default');
        if (in_array($transporte, ['log', 'array'], true) && ! Mail::getFacadeRoot() instanceof MailFake) {
            throw new \RuntimeException('Transporte de e-mail inseguro para credenciais; configure MAIL_MAILER=smtp.');
        }

        Mail::to($destinatario)->send($mensagem);
    }
}
