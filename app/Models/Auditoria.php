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
        'sessao_elevada_id',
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
    /** Módulos reservados: Kit privativo e financeiro pertinente ao Tesoureiro; integral somente perfil elevado (1.12). */
    public const MODULOS_RESERVADOS = ['kit', 'financeiro'];

    public function visivelPara(string $perfil): bool
    {
        if ($perfil === 'integral') {
            return true;
        }
        if ($perfil === 'kit') {
            return $this->modulo !== 'financeiro';
        }
        if ($perfil === 'financeiro') {
            return $this->modulo !== 'kit';
        }

        return ! in_array((string) $this->modulo, self::MODULOS_RESERVADOS, true);
    }

    public function projetar(string $perfil = 'institucional'): array
    {
        $ocorrido = $this->getAttribute('ocorrido_em');
        $utc = $ocorrido instanceof \DateTimeInterface ? CarbonImmutable::instance($ocorrido)->utc()->toIso8601String() : null;
        $local = $ocorrido instanceof \DateTimeInterface ? CarbonImmutable::instance($ocorrido)->timezone('America/Bahia')->format('d/m/Y H:i:s') : null;
        if (! $this->visivelPara($perfil)) {
            return ['id' => (int) $this->getKey(), 'redigido' => true];
        }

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
            // Metadados de rede só no perfil integral (elevado); consulta institucional não os recebe.
            'ip_origem' => $perfil === 'integral' ? $this->ip_origem : null,
            'user_agent' => $perfil === 'integral' ? $this->user_agent : null,
        ];
    }
}
