<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Custodia extends Model
{
    protected $table = 'custodias';

    protected $fillable = [
        'instalacao_id', 'usuario_id', 'referencia_cofre', 'politica_versao',
        'versao', 'metodo_mfa', 'verificador', 'estado', 'revogada_em', 'revisao',
    ];

    protected $hidden = ['verificador'];

    protected function casts(): array
    {
        return [
            'versao' => 'integer',
            'revisao' => 'integer',
            'revogada_em' => UtcDatetime::class,
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
