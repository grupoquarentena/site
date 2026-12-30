<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Auditoria extends Model
{
    public $timestamps = false;

    protected $table = 'auditorias';

    protected $fillable = [
        'usuario_id',
        'ator_tipo',
        'ator_referencia',
        'correlacao_id',
        'origem',
        'ip_origem',
        'user_agent',
        'modulo',
        'justificativa',
        'tipo_acesso',
        'acao',
        'entidade',
        'entidade_id',
        'antes_redigido',
        'depois_redigido',
        'ocorrido_em',
    ];

    protected function casts(): array
    {
        return [
            'antes_redigido' => 'array',
            'depois_redigido' => 'array',
            'ocorrido_em' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
