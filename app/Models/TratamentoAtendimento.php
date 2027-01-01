<?php

namespace App\Models;

use App\Casts\InstanteUtc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TratamentoAtendimento extends Model
{
    protected $table = 'tratamentos_atendimento';

    protected $fillable = [
        'solicitacao_id', 'versao', 'autor_id', 'instante_utc', 'acao', 'estado', 'decisao', 'motivo',
        'conferencia_ref', 'projecao_sanitizada', 'efeito_ref', 'encaminhamento_ref', 'resposta_cifrada',
        'destino_canal_cifrado', 'resultado', 'evidencia_ref', 'correlacao',
    ];

    protected $hidden = ['resposta_cifrada', 'destino_canal_cifrado'];

    protected function casts(): array
    {
        return [
            'versao' => 'integer',
            'instante_utc' => InstanteUtc::class,
            'resposta_cifrada' => 'encrypted',
            'destino_canal_cifrado' => 'encrypted',
        ];
    }

    /** @return BelongsTo<SolicitacaoAtendimento, $this> */
    public function solicitacao(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoAtendimento::class, 'solicitacao_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }
}
