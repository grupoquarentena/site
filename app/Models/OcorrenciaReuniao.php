<?php

namespace App\Models;

use App\Casts\InstanteUtc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OcorrenciaReuniao extends Model
{
    protected $table = 'ocorrencias_reuniao';

    protected $fillable = [
        'horario_reuniao_id', 'reuniao_id', 'tipo_reuniao_id', 'origem', 'data_local', 'fuso',
        'inicio_utc', 'fim_utc', 'estado', 'motivo_cancelamento', 'versao', 'tipo_versao', 'reuniao_versao',
    ];

    protected function casts(): array
    {
        return [
            'inicio_utc' => InstanteUtc::class,
            'fim_utc' => InstanteUtc::class,
            'versao' => 'integer',
            'tipo_versao' => 'integer',
            'reuniao_versao' => 'integer',
        ];
    }

    /** @return BelongsTo<HorarioReuniao, $this> */
    public function horario(): BelongsTo
    {
        return $this->belongsTo(HorarioReuniao::class, 'horario_reuniao_id');
    }

    /** @return BelongsTo<Reuniao, $this> */
    public function reuniao(): BelongsTo
    {
        return $this->belongsTo(Reuniao::class, 'reuniao_id');
    }

    /** @return BelongsTo<TipoReuniao, $this> */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoReuniao::class, 'tipo_reuniao_id');
    }

    /** @return HasMany<EscalaReuniao, $this> */
    public function escalas(): HasMany
    {
        return $this->hasMany(EscalaReuniao::class, 'ocorrencia_id');
    }
}
