<?php

namespace App\Models;

use App\Funcionalidades\Identidade\NomeBusca;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pessoa extends Model
{
    protected $table = 'pessoas';

    protected $fillable = [
        'nome_exibicao',
        'telefone_cipher',
        'email_cipher',
        'estado',
        'pais',
        'ativo',
    ];

    protected $hidden = ['notas_restritas', 'telefone_cipher', 'email_cipher'];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'revisao' => 'integer',
            'notas_restritas' => 'encrypted',
            'telefone_cipher' => 'encrypted',
            'email_cipher' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Pessoa $pessoa): void {
            if ($pessoa->isDirty('nome_exibicao') || $pessoa->getAttribute('nome_busca') === null) {
                $pessoa->setAttribute('nome_busca', NomeBusca::normalizar((string) $pessoa->nome_exibicao));
            }
        });
    }

    public function getTelefoneAttribute(): ?string
    {
        $valor = $this->getAttribute('telefone_cipher');

        return is_string($valor) ? $valor : null;
    }

    public function setTelefoneAttribute(?string $valor): void
    {
        $this->setAttribute('telefone_cipher', $valor === null || trim($valor) === '' ? null : trim($valor));
    }

    public function getEmailAttribute(): ?string
    {
        $valor = $this->getAttribute('email_cipher');

        return is_string($valor) ? $valor : null;
    }

    public function setEmailAttribute(?string $valor): void
    {
        $this->setAttribute('email_cipher', $valor === null || trim($valor) === '' ? null : mb_strtolower(trim($valor)));
    }

    /** @return HasOne<Usuario, $this> */
    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class);
    }
}
