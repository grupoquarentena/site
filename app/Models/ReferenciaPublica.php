<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferenciaPublica extends Model
{
    protected $table = 'referencias_publicas';

    protected $fillable = ['rotulo', 'url', 'classificacao', 'ativa', 'revisao', 'autor_id'];

    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'ativa' => 'boolean',
            'revisao' => 'integer',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }
}
