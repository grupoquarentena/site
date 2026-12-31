<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PermissaoUsuario extends Model
{
    protected $table = 'permissoes_usuario';

    protected $fillable = [
        'usuario_id', 'permissao_id', 'concedida_por_usuario_id', 'escopo',
        'inicio', 'validade', 'motivo', 'revogada_em', 'revogada_por_usuario_id',
        'motivo_revogacao', 'revisao',
    ];

    protected $hidden = ['motivo', 'motivo_revogacao'];

    protected function casts(): array
    {
        return [
            'inicio' => UtcDatetime::class,
            'validade' => UtcDatetime::class,
            'revogada_em' => UtcDatetime::class,
            'revisao' => 'integer',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** @return BelongsTo<Permissao, $this> */
    public function permissao(): BelongsTo
    {
        return $this->belongsTo(Permissao::class, 'permissao_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function concedente(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'concedida_por_usuario_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function revogador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revogada_por_usuario_id');
    }
}
