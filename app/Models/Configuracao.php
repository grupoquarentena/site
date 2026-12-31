<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Configuracao extends Model
{
    public $timestamps = false;

    protected $table = 'configuracoes';

    protected $fillable = ['chave', 'versao', 'valor_publicavel', 'autor_id', 'criado_em'];

    protected function casts(): array
    {
        return [
            'versao' => 'integer',
            'valor_publicavel' => 'array',
            'criado_em' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }
}
