<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AvisoProtocoloMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $protocolo,
        public readonly string $categoria,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Novo protocolo registrado — '.$this->protocolo);
    }

    public function content(): Content
    {
        return new Content(text: 'emails.aviso-protocolo');
    }
}
