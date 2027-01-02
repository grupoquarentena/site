<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModeloMensagem extends Model
{
    protected $table = 'modelos_mensagem';

    protected $fillable = ['chave', 'nome', 'tipo', 'ativo', 'conteudo_cipher', 'variaveis', 'versao', 'revisao', 'aprovado_em', 'autor_id'];

    protected $hidden = ['conteudo_cipher'];

    protected function casts(): array
    {
        return [
            'conteudo_cipher' => 'encrypted',
            'variaveis' => 'array',
            'ativo' => 'boolean',
            'versao' => 'integer',
            'revisao' => 'integer',
            'aprovado_em' => UtcDatetime::class,
        ];
    }

    /** @return HasMany<VersaoModelo, $this> */
    public function versoes(): HasMany
    {
        return $this->hasMany(VersaoModelo::class, 'modelo_id')->orderBy('versao');
    }
}
