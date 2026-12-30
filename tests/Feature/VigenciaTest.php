<?php

namespace Tests\Feature;

use App\Funcionalidades\Servico\Vigencia;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class VigenciaTest extends TestCase
{
    public function test_limites_civis_em_america_bahia_convertidos_para_utc(): void
    {
        $this->assertSame('2026-12-01T03:00:00+00:00', Vigencia::inicioCivil('2026-12-01')->toIso8601String());
        $this->assertSame('2027-01-01T03:00:00+00:00', Vigencia::terminoExclusivo('2026-12-31')->toIso8601String());
    }

    public function test_mes_curto_e_ano_bissexto(): void
    {
        $this->assertSame('2027-03-01T03:00:00+00:00', Vigencia::terminoExclusivo('2027-02-28')->toIso8601String());
        $this->assertSame('2028-03-01T03:00:00+00:00', Vigencia::terminoExclusivo('2028-02-29')->toIso8601String());
        $this->assertFalse(Vigencia::dataCivilValida('2027-02-29'));
        $this->assertTrue(Vigencia::dataCivilValida('2028-02-29'));
    }

    public function test_vigencia_nas_fronteiras_antes_no_instante_e_depois(): void
    {
        $inicio = Vigencia::inicioCivil('2026-12-01');
        $termino = Vigencia::terminoExclusivo('2026-12-31');
        $instante = CarbonImmutable::createFromTimestampUTC($inicio->getTimestamp() - 1);

        $this->assertFalse(Vigencia::vigenteNoInstante($inicio, $termino, $instante));
        $this->assertTrue(Vigencia::vigenteNoInstante($inicio, $termino, $inicio));

        $ultimo = CarbonImmutable::createFromTimestampUTC($termino->getTimestamp() - 1);
        $this->assertTrue(Vigencia::vigenteNoInstante($inicio, $termino, $ultimo));
        $this->assertFalse(Vigencia::vigenteNoInstante($inicio, $termino, $termino));
    }
}
