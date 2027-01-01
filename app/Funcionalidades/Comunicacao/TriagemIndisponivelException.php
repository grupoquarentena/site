<?php

namespace App\Funcionalidades\Comunicacao;

class TriagemIndisponivelException extends \RuntimeException
{
    public function __construct(string $message = 'Triagem de pedidos indisponível (pendente de homologação).')
    {
        parent::__construct($message);
    }
}
