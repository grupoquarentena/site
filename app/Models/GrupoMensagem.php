<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrupoMensagem extends Model
{
    protected $table = 'grupos_mensagem';

    protected $fillable = ['nome', 'identificador_cipher', 'identificador_hash', 'finalidade', 'ativo', 'autorizado_por', 'autorizado_em'];

    protected $hidden = ['identificador_cipher'];

    protected function casts(): array
    {
        return [
            'identificador_cipher' => 'encrypted',
            'ativo' => 'boolean',
            'autorizado_em' => UtcDatetime::class,
        ];
    }

    /** @return HasMany<MensagemSaida, $this> */
    public function mensagens(): HasMany
    {
        return $this->hasMany(MensagemSaida::class, 'grupo_id');
    }
}
