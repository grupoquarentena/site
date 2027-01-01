<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExecucaoRotina extends Model
{
    protected $table = 'execucoes_rotinas';

    protected $fillable = ['rotina_id', 'rotina_chave', 'iniciada_em', 'terminada_em', 'status', 'correlacao', 'erro_redigido', 'heartbeat_em'];

    protected function casts(): array
    {
        return [
            'iniciada_em' => UtcDatetime::class,
            'terminada_em' => UtcDatetime::class,
            'heartbeat_em' => UtcDatetime::class,
        ];
    }

    /** @return BelongsTo<RotinaProgramada, $this> */
    public function rotina(): BelongsTo
    {
        return $this->belongsTo(RotinaProgramada::class, 'rotina_id');
    }
}
