<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Integracao extends Model
{
    protected $table = 'integracoes';

    protected $fillable = [
        'chave', 'nome', 'endpoint', 'versao_api', 'webhook_url', 'parametros',
        'ativo', 'editavel_por', 'escopo', 'modificado_por', 'revisao', 'teste_seq',
    ];

    protected $hidden = ['parametros'];

    protected function casts(): array
    {
        return [
            'parametros' => 'array',
            'ativo' => 'boolean',
            'revisao' => 'integer',
            'teste_seq' => 'integer',
        ];
    }

    /** @return HasMany<CredencialIntegracao, $this> */
    public function credenciais(): HasMany
    {
        return $this->hasMany(CredencialIntegracao::class, 'integracao_id');
    }
}
