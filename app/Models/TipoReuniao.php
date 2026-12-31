<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TipoReuniao extends Model
{
    protected $table = 'tipos_reuniao';

    protected $fillable = ['nome', 'formato', 'elegibilidade', 'ativo', 'versao'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'versao' => 'integer'];
    }

    /** @return HasMany<Reuniao, $this> */
    public function reunioes(): HasMany
    {
        return $this->hasMany(Reuniao::class, 'tipo_padrao_id');
    }
}
