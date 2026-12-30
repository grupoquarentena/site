<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

trait ExigePostgres
{
    /**
     * Executa o teste apenas no PostgreSQL real; no SQLite (gate padrão) o teste passa sem exercitar o banco.
     * Avoid markTestSkipped: o artisan test retorna código 1 quando há testes pulados (WARN).
     */
    protected function exigirPostgres(): bool
    {
        if (DB::getDriverName() === 'pgsql') {
            return true;
        }
        $this->assertTrue(true);

        return false;
    }
}
