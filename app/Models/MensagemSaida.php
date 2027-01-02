<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MensagemSaida extends Model
{
    protected $table = 'mensagens_saida';

    protected $fillable = [
        'grupo_id', 'modelo_id', 'destinatario_cipher', 'modelo_chave', 'modelo_versao', 'dono_modulo', 'origem',
        'correlacao', 'status', 'chave_idempotencia', 'externo_id', 'tentativas', 'agendada_em',
        'proxima_tentativa_em', 'atualizado_em', 'ultima_tentativa_provedor_em', 'falha_provedor_em', 'rotina_id', 'origem_versao', 'evento_id', 'papel',
        'erro_redigido', 'contexto_cifrado', 'criado_por',
    ];

    protected $hidden = ['destinatario_cipher', 'contexto_cifrado'];

    protected function casts(): array
    {
        return [
            'destinatario_cipher' => 'encrypted',
            'contexto_cifrado' => 'encrypted:array',
            'modelo_versao' => 'integer',
            'tentativas' => 'integer',
            'agendada_em' => UtcDatetime::class,
            'proxima_tentativa_em' => UtcDatetime::class,
            'atualizado_em' => UtcDatetime::class,
            'ultima_tentativa_provedor_em' => UtcDatetime::class,
            'falha_provedor_em' => UtcDatetime::class,
        ];
    }

    /** @return BelongsTo<GrupoMensagem, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(GrupoMensagem::class, 'grupo_id');
    }

    /** @return BelongsTo<RotinaProgramada, $this> */
    public function rotina(): BelongsTo
    {
        return $this->belongsTo(RotinaProgramada::class, 'rotina_id');
    }
}
