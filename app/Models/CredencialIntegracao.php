<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CredencialIntegracao extends Model
{
    protected $table = 'credenciais_integracao';

    protected $fillable = [
        'integracao_id', 'provedor', 'segredo_ref', 'segredo_cifrado',
        'rotacionado_em', 'versao', 'confirmada_em', 'endpoint_confirmado', 'criado_por',
    ];

    protected $hidden = ['segredo_cifrado'];

    protected function casts(): array
    {
        return [
            'segredo_cifrado' => 'encrypted',
            'rotacionado_em' => 'immutable_datetime',
            'confirmada_em' => 'immutable_datetime',
            'versao' => 'integer',
        ];
    }

    /** @return BelongsTo<Integracao, $this> */
    public function integracao(): BelongsTo
    {
        return $this->belongsTo(Integracao::class, 'integracao_id');
    }
}
