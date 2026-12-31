<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reuniao extends Model
{
    protected $table = 'reunioes';

    /** Acesso público apenas: nunca há campo de senha de anfitrião/admin. */
    protected $fillable = ['tipo_padrao_id', 'nome', 'ativo', 'zoom_url_publica', 'zoom_id_publico', 'orientacao_publica', 'versao'];

    protected $hidden = [];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'versao' => 'integer'];
    }

    /** @return BelongsTo<TipoReuniao, $this> */
    public function tipoPadrao(): BelongsTo
    {
        return $this->belongsTo(TipoReuniao::class, 'tipo_padrao_id');
    }

    /** @return HasMany<HorarioReuniao, $this> */
    public function horarios(): HasMany
    {
        return $this->hasMany(HorarioReuniao::class, 'reuniao_id');
    }

    /** @return HasMany<OcorrenciaReuniao, $this> */
    public function ocorrencias(): HasMany
    {
        return $this->hasMany(OcorrenciaReuniao::class, 'reuniao_id');
    }
}
