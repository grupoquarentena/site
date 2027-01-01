<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;

class RotinaProgramada extends Model
{
    protected $table = 'rotinas_programadas';

    protected $fillable = ['chave', 'nome', 'ativo', 'agenda', 'dono_modulo', 'proxima_execucao', 'versao', 'modelo_chave', 'destino_ref_cipher'];

    protected $hidden = ['destino_ref_cipher'];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'agenda' => 'array',
            'proxima_execucao' => UtcDatetime::class,
            'versao' => 'integer',
            'destino_ref_cipher' => 'encrypted',
        ];
    }
}
