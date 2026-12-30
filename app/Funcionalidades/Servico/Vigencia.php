<?php

namespace App\Funcionalidades\Servico;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;

final class Vigencia
{
    public const FUSO = 'America/Bahia';

    public static function dataCivilValida(string $data): bool
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $data);

        return $dt !== false && $dt->format('Y-m-d') === $data;
    }

    /** Início civil inclusivo (00:00 America/Bahia) convertido a UTC. */
    public static function inicioCivil(string $data): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $data, self::FUSO)->utc();
    }

    /** Término civil inclusivo: limite exclusivo é 00:00 do dia seguinte (America/Bahia) em UTC. */
    public static function terminoExclusivo(string $data): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $data, self::FUSO)->addDay()->utc();
    }

    public static function vigenteNoInstante(CarbonInterface $inicio, CarbonInterface $termino, ?CarbonInterface $em = null): bool
    {
        $agora = ($em ?? CarbonImmutable::now())->utc();

        return $agora->greaterThanOrEqualTo(CarbonImmutable::instance($inicio)->utc())
            && $agora->lessThan(CarbonImmutable::instance($termino)->utc());
    }
}
