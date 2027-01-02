<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegraServico extends Model
{
    protected $table = 'regras_servico';

    protected $fillable = ['chave', 'habilitada', 'autor_id'];

    protected function casts(): array
    {
        return [
            'habilitada' => 'boolean',
            'revisao' => 'integer',
        ];
    }

    /** @return HasMany<ConfirmacaoServico, $this> */
    public function confirmacoes(): HasMany
    {
        return $this->hasMany(ConfirmacaoServico::class, 'regra_id');
    }
}
