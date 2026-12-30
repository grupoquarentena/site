<?php

namespace App\Funcionalidades\Identidade;

final class ProvaVerificada
{
    public function __construct(
        public readonly string $provaId,
        public readonly string $instalacaoId,
        public readonly int $operadorId,
        public readonly int $beneficiarioId,
        public readonly string $encargo,
        public readonly string $inicio,
        public readonly string $termino,
        public readonly string $motivo,
        public readonly string $aprovador,
        public readonly string $referencia,
        public readonly string $emissor,
        public readonly string $digest,
    ) {}
}
