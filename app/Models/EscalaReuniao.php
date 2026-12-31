<?php

namespace App\Models;

use App\Casts\InstanteUtc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EscalaReuniao extends Model
{
    protected $table = 'escalas_reuniao';

    protected $fillable = [
        'ocorrencia_id', 'designacao_servico_id', 'pessoa_id', 'usuario_id', 'funcao', 'aptidao_ref',
        'inicio_utc', 'fim_utc', 'anterior_id', 'autor_id', 'motivo', 'versao', 'registrada_em', 'substituida_em',
    ];

    protected function casts(): array
    {
        return [
            'inicio_utc' => InstanteUtc::class,
            'fim_utc' => InstanteUtc::class,
            'registrada_em' => InstanteUtc::class,
            'substituida_em' => InstanteUtc::class,
            'versao' => 'integer',
        ];
    }

    /** @return BelongsTo<OcorrenciaReuniao, $this> */
    public function ocorrencia(): BelongsTo
    {
        return $this->belongsTo(OcorrenciaReuniao::class, 'ocorrencia_id');
    }

    /** @return BelongsTo<DesignacaoServico, $this> */
    public function designacao(): BelongsTo
    {
        return $this->belongsTo(DesignacaoServico::class, 'designacao_servico_id');
    }

    /** @return BelongsTo<Pessoa, $this> */
    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }

    /** @return BelongsTo<EscalaReuniao, $this> */
    public function anterior(): BelongsTo
    {
        return $this->belongsTo(EscalaReuniao::class, 'anterior_id');
    }
}
