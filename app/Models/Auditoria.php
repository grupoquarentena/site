<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Auditoria extends Model
{
    public $timestamps = false;

    protected $table = 'auditorias';

    protected $fillable = [
        'usuario_id',
        'ator_tipo',
        'ator_referencia',
        'correlacao_id',
        'origem',
        'ip_origem',
        'user_agent',
        'modulo',
        'justificativa',
        'tipo_acesso',
        'acao',
        'entidade',
        'entidade_id',
        'antes_redigido',
        'depois_redigido',
        'ocorrido_em',
    ];

    protected function casts(): array
    {
        return [
            'antes_redigido' => 'array',
            'depois_redigido' => 'array',
            'ocorrido_em' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /**
     * Projeção permitida por finalidade antes da serialização (whitelist explícita; nunca dados brutos).
     *
     * @return array<string, mixed>
     */
    public function projetar(): array
    {
        $ocorrido = $this->getAttribute('ocorrido_em');
        $utc = $ocorrido instanceof \DateTimeInterface ? CarbonImmutable::instance($ocorrido)->utc()->toIso8601String() : null;
        $local = $ocorrido instanceof \DateTimeInterface ? CarbonImmutable::instance($ocorrido)->timezone('America/Bahia')->format('d/m/Y H:i:s') : null;

        return [
            'id' => (int) $this->getKey(),
            'ocorrido_em_utc' => $utc,
            'ocorrido_em_local' => $local,
            'ator_tipo' => $this->ator_tipo,
            'usuario_id' => $this->usuario_id,
            'ator_nome' => $this->usuario?->pessoa?->nome_exibicao,
            'ator_referencia' => $this->ator_referencia,
            'origem' => $this->origem,
            'modulo' => $this->modulo,
            'acao' => $this->acao,
            'entidade' => $this->entidade,
            'entidade_id' => $this->entidade_id,
            'correlacao_id' => $this->correlacao_id,
            'justificativa' => $this->justificativa,
            'antes' => $this->antes_redigido,
            'depois' => $this->depois_redigido,
            'ip_origem' => $this->ip_origem,
            'user_agent' => $this->user_agent,
        ];
    }
}
