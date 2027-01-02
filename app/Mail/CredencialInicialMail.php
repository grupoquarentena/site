<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CredencialInicialMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $nome,
        public readonly string $email,
        public readonly string $senhaInicial,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Sua conta pessoal no Grupo QuarenteNA',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.credencial-inicial',
        );
    }
}
