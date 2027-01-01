<?php

namespace App\Funcionalidades\Integracoes\Legado;

use RuntimeException;

class DiagnosticoLegadoException extends RuntimeException
{
    public function __construct(string $mensagem, private readonly string $codigo = 'DIAGNOSTICO_LEGADO_FALHA')
    {
        parent::__construct($mensagem);
    }

    public function codigo(): string
    {
        return $this->codigo;
    }
}
