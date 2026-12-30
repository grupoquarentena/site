<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Encargo extends Model
{
    protected $table = 'encargos';

    protected $fillable = ['codigo', 'nome', 'tipo', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    /** @return HasMany<DesignacaoServico, $this> */
    public function designacoes(): HasMany
    {
        return $this->hasMany(DesignacaoServico::class);
    }
}
