<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Usuario extends Authenticatable
{
    protected $table = 'usuarios';

    protected $fillable = ['pessoa_id', 'email', 'password', 'ativo', 'pendente_ativacao'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'pendente_ativacao' => 'boolean',
            'versao_autenticacao' => 'integer',
            'revisao' => 'integer',
            'password' => 'hashed',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtolower(trim($value)));
    }

    /** @return BelongsTo<Pessoa, $this> */
    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class);
    }
}
