<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Datas persistidas em UTC (timestamptz) lidas como UTC, independente do fuso da aplicação.
 *
 * @implements CastsAttributes<CarbonImmutable, CarbonImmutable|string>
 */
class UtcDatetime implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::parse(is_string($value) ? $value : (string) $value, 'UTC')->utc();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::parse($value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:sP') : (string) $value)
            ->utc()
            ->format('Y-m-d H:i:s');
    }
}
