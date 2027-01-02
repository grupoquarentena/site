<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VersaoModelo extends Model
{
    protected $table = 'versoes_modelo';

    public $timestamps = false;

    protected $fillable = ['modelo_id', 'versao', 'conteudo_cipher', 'variaveis', 'autor_id', 'criado_em', 'aprovado_em'];

    protected $hidden = ['conteudo_cipher'];

    protected function casts(): array
    {
        return [
            'conteudo_cipher' => 'encrypted',
            'variaveis' => 'array',
            'versao' => 'integer',
            'criado_em' => UtcDatetime::class,
            'aprovado_em' => UtcDatetime::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (VersaoModelo $versao): void {
            foreach (['modelo_id', 'versao', 'conteudo_cipher', 'variaveis', 'autor_id', 'criado_em'] as $imutavel) {
                if ($versao->isDirty($imutavel)) {
                    throw new \RuntimeException('Versão de modelo é imutável.');
                }
            }
            if ($versao->getOriginal('aprovado_em') !== null && $versao->isDirty('aprovado_em')) {
                throw new \RuntimeException('Aprovação de versão é imutável.');
            }
        });
        static::deleting(function (): never {
            throw new \RuntimeException('Versão de modelo não pode ser excluída.');
        });
    }

    /** @return BelongsTo<ModeloMensagem, $this> */
    public function modelo(): BelongsTo
    {
        return $this->belongsTo(ModeloMensagem::class, 'modelo_id');
    }
}
