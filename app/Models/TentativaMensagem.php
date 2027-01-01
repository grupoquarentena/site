<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TentativaMensagem extends Model
{
    protected $table = 'tentativas_mensagem';

    public $timestamps = false;

    protected $fillable = ['mensagem_id', 'tentativa', 'iniciada_em', 'resultado', 'falha_provedor'];

    protected function casts(): array
    {
        return [
            'tentativa' => 'integer',
            'iniciada_em' => UtcDatetime::class,
            'falha_provedor' => 'boolean',
        ];
    }

    /** @return BelongsTo<MensagemSaida, $this> */
    public function mensagem(): BelongsTo
    {
        return $this->belongsTo(MensagemSaida::class, 'mensagem_id');
    }
}
