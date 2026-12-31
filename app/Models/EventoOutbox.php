<?php

namespace App\Models;

use App\Casts\InstanteUtc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventoOutbox extends Model
{
    protected $table = 'eventos_outbox';

    protected $fillable = [
        'tipo', 'versao_contrato', 'chave_evento', 'solicitacao_id', 'ocorrido_em', 'correlacao',
        'categoria', 'finalidade', 'intencoes', 'estado',
    ];

    protected function casts(): array
    {
        return [
            'intencoes' => 'array',
            'ocorrido_em' => InstanteUtc::class,
        ];
    }

    /** @return BelongsTo<SolicitacaoAtendimento, $this> */
    public function solicitacao(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoAtendimento::class, 'solicitacao_id');
    }
}
