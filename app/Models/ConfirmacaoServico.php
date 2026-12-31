<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfirmacaoServico extends Model
{
    protected $table = 'confirmacoes_servico';

    protected $fillable = [
        'designacao_id', 'regra_id', 'versao_regra', 'confirmador_ref',
        'registrado_por_usuario_id', 'motivo', 'referencia', 'correlacao_id', 'estado', 'processado_em',
    ];

    protected $hidden = ['confirmador_ref', 'referencia', 'motivo'];

    protected function casts(): array
    {
        return [
            'versao_regra' => 'integer',
            'revisao' => 'integer',
            'processado_em' => UtcDatetime::class,
        ];
    }

    /** @return BelongsTo<DesignacaoServico, $this> */
    public function designacao(): BelongsTo
    {
        return $this->belongsTo(DesignacaoServico::class, 'designacao_id');
    }

    /** @return BelongsTo<RegraServico, $this> */
    public function regra(): BelongsTo
    {
        return $this->belongsTo(RegraServico::class, 'regra_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function registrador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por_usuario_id');
    }
}
