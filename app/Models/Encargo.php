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

    protected static function booted(): void
    {
        static::creating(function (Encargo $encargo): void {
            // Caminhos legados (bootstrap/testes) continuam válidos após o endurecimento NOT NULL do catálogo.
            if ($encargo->getAttribute('responsabilidades') === null) {
                $encargo->setAttribute('responsabilidades', ['Pendente de detalhamento editorial']);
            }
            $encargo->duracao_quantidade ??= 1;
            $encargo->duracao_unidade ??= 'ano';
            $encargo->decisao_ref ??= 'catalogo-inicial';
            $encargo->revisao ??= 1;
        });
    }

    /** @return HasMany<DesignacaoServico, $this> */
    public function designacoes(): HasMany
    {
        return $this->hasMany(DesignacaoServico::class);
    }
}
