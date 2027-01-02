<?php

namespace App\Funcionalidades\Identidade;

final class ResultadoInicializacao
{
    public function __construct(
        public readonly int $designacaoId,
        public readonly int $inicializacaoId,
        public readonly int $auditoriaId,
        public readonly string $correlacaoId,
    ) {}
}
