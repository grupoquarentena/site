<?php

namespace App\Models;

use App\Casts\InstanteUtc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SolicitacaoAtendimento extends Model
{
    protected $table = 'solicitacoes_atendimento';

    /** Conteúdo original (assunto/relato/contato) é cifrado em repouso e nunca vai para projeções comuns. */
    protected $fillable = [
        'protocolo', 'categoria', 'assunto_cifrado', 'relato_cifrado', 'contato_cifrado', 'chave_ref',
        'contexto_protegido', 'submissao_protegida', 'identidade_operacao_protegida', 'estado', 'versao', 'correlacao', 'recebida_em',
        'responsavel_id', 'alvo_tipo', 'alvo_id', 'pendencia', 'projecao_sanitizada', 'projecao_liberada_em', 'conferencia_ref', 'contato_liberado_cifrado',
    ];

    protected $hidden = ['assunto_cifrado', 'relato_cifrado', 'contato_cifrado', 'contexto_protegido', 'submissao_protegida', 'identidade_operacao_protegida', 'contato_liberado_cifrado'];

    protected function casts(): array
    {
        return [
            'assunto_cifrado' => 'encrypted',
            'relato_cifrado' => 'encrypted',
            'contato_cifrado' => 'encrypted',
            'contato_liberado_cifrado' => 'encrypted',
            'projecao_liberada_em' => InstanteUtc::class,
            'versao' => 'integer',
            'recebida_em' => InstanteUtc::class,
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsavel_id');
    }

    /** @return HasMany<TratamentoAtendimento, $this> */
    public function tratamentos(): HasMany
    {
        return $this->hasMany(TratamentoAtendimento::class, 'solicitacao_id');
    }

    /** @return HasMany<EventoOutbox, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoOutbox::class, 'solicitacao_id');
    }
}
