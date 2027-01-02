<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inicializacao extends Model
{
    public $timestamps = false;

    protected $table = 'inicializacoes';

    protected $fillable = [
        'instalacao_id',
        'singleton',
        'prova_id',
        'consumida_em',
        'operador_id',
        'beneficiario_id',
        'designacao_id',
        'auditoria_id',
        'aprovador',
        'referencia',
        'digest',
    ];

    protected function casts(): array
    {
        return [
            'singleton' => 'boolean',
            'consumida_em' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function operador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'operador_id');
    }

    /** @return BelongsTo<Pessoa, $this> */
    public function beneficiario(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class, 'beneficiario_id');
    }

    /** @return BelongsTo<DesignacaoServico, $this> */
    public function designacao(): BelongsTo
    {
        return $this->belongsTo(DesignacaoServico::class, 'designacao_id');
    }

    /** @return BelongsTo<Auditoria, $this> */
    public function auditoria(): BelongsTo
    {
        return $this->belongsTo(Auditoria::class, 'auditoria_id');
    }
}
