<?php

namespace App\Models;

use App\Casts\UtcDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessaoElevada extends Model
{
    protected $table = 'sessoes_elevadas';

    protected $fillable = [
        'usuario_id', 'sessao_id', 'verificado_em', 'mfa_metodo', 'aberto_em', 'expira_em',
        'ultima_atividade_em', 'limite_inatividade_minutos', 'justificativa', 'politica_versao',
        'versao_custodia', 'versao_autenticacao', 'encerrado_em', 'encerrado_motivo', 'revisao',
    ];

    protected $hidden = ['sessao_id'];

    protected function casts(): array
    {
        return [
            'verificado_em' => UtcDatetime::class,
            'aberto_em' => UtcDatetime::class,
            'expira_em' => UtcDatetime::class,
            'ultima_atividade_em' => UtcDatetime::class,
            'encerrado_em' => UtcDatetime::class,
            'limite_inatividade_minutos' => 'integer',
            'versao_custodia' => 'integer',
            'versao_autenticacao' => 'integer',
            'revisao' => 'integer',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
