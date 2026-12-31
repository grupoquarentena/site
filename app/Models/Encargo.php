<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Encargo extends Model
{
    protected $table = 'encargos';

    protected $fillable = [
        'codigo',
        'nome',
        'tipo',
        'ativo',
        'responsabilidades',
        'duracao_quantidade',
        'duracao_unidade',
        'decisao_ref',
    ];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'responsabilidades' => 'array',
            'duracao_quantidade' => 'integer',
            'revisao' => 'integer',
        ];
    }

    /** @return HasMany<DesignacaoServico, $this> */
    public function designacoes(): HasMany
    {
        return $this->hasMany(DesignacaoServico::class);
    }
}
