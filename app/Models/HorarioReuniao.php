<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HorarioReuniao extends Model
{
    protected $table = 'horarios_reuniao';

    protected $fillable = ['reuniao_id', 'encargo_id', 'dia_semana', 'inicio_local', 'fim_local', 'fuso', 'ativo', 'versao'];

    protected function casts(): array
    {
        return ['dia_semana' => 'integer', 'ativo' => 'boolean', 'versao' => 'integer'];
    }

    /** @return BelongsTo<Reuniao, $this> */
    public function reuniao(): BelongsTo
    {
        return $this->belongsTo(Reuniao::class, 'reuniao_id');
    }

    /** @return BelongsTo<Encargo, $this> */
    public function encargo(): BelongsTo
    {
        return $this->belongsTo(Encargo::class, 'encargo_id');
    }

    /** @return HasMany<OcorrenciaReuniao, $this> */
    public function ocorrencias(): HasMany
    {
        return $this->hasMany(OcorrenciaReuniao::class, 'horario_reuniao_id');
    }
}
