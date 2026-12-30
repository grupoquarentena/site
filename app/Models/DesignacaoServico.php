<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignacaoServico extends Model
{
    public const STATUS = ['ativo', 'concluido', 'entregue', 'destituido'];

    protected $table = 'designacoes_servico';

    protected $fillable = ['pessoa_id', 'encargo_id', 'inicio', 'termino', 'status'];

    protected function casts(): array
    {
        return [
            'inicio' => UtcDatetime::class,
            'termino' => UtcDatetime::class,
        ];
    }

    /** @return BelongsTo<Pessoa, $this> */
    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class);
    }

    /** @return BelongsTo<Encargo, $this> */
    public function encargo(): BelongsTo
    {
        return $this->belongsTo(Encargo::class);
    }
}
