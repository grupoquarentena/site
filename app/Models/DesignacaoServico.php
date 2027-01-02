<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignacaoServico extends Model
{
    public const STATUS = ['ativo', 'concluido', 'entregue', 'destituido'];

    protected $table = 'designacoes_servico';

    protected $fillable = ['pessoa_id', 'encargo_id', 'inicio', 'termino', 'status', 'motivo', 'decisao_ref', 'substitui_id', 'encerrada_em', 'terminado_por_usuario_id', 'motivo_termino', 'fundamento_ref', 'efetivo_em', 'registrado_em', 'horario_reuniao_id'];

    protected function casts(): array
    {
        return [
            'inicio' => UtcDatetime::class,
            'termino' => UtcDatetime::class,
            'encerrada_em' => UtcDatetime::class,
            'efetivo_em' => UtcDatetime::class,
            'registrado_em' => UtcDatetime::class,
            'revisao' => 'integer',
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

    /** @return BelongsTo<DesignacaoServico, $this> */
    public function substitui(): BelongsTo
    {
        return $this->belongsTo(DesignacaoServico::class, 'substitui_id');
    }
}
