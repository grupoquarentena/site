<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;

class PreviaModelo extends Model
{
    protected $table = 'previas_modelo';

    public $timestamps = false;

    protected $fillable = ['modelo_id', 'versao', 'hash_conteudo', 'operador_id', 'criado_em', 'usado_em'];

    protected function casts(): array
    {
        return ['versao' => 'integer', 'criado_em' => UtcDatetime::class, 'usado_em' => UtcDatetime::class];
    }
}
