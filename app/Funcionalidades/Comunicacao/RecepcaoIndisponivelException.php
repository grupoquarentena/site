<?php

namespace App\Funcionalidades\Comunicacao;

class RecepcaoIndisponivelException extends \RuntimeException
{
    public function __construct(string $message = 'Recepção de solicitações indisponível.')
    {
        parent::__construct($message);
    }
}
