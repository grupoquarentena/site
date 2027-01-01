<?php

namespace App\Funcionalidades\Comunicacao;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

class EnviarEmail
{
    public function enviar(string $destinatario, Mailable $mensagem): void
    {
        if (filter_var($destinatario, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Endereço de e-mail inválido.');
        }

        Mail::to($destinatario)->send($mensagem);
    }
}
