<?php

namespace App\Models;

use App\Casts\InstanteUtc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SolicitacaoAtendimento extends Model
{
    protected $table = 'solicitacoes_atendimento';

    /** Conteúdo original (assunto/relato/contato) é cifrado em repouso e nunca vai para projeções comuns. */
    protected $fillable = [
        'protocolo', 'categoria', 'assunto_cifrado', 'relato_cifrado', 'contato_cifrado', 'chave_ref',
        'contexto_protegido', 'submissao_protegida', 'identidade_operacao_protegida', 'estado', 'versao', 'correlacao', 'recebida_em',
    ];

    protected $hidden = ['assunto_cifrado', 'relato_cifrado', 'contato_cifrado', 'contexto_protegido', 'submissao_protegida', 'identidade_operacao_protegida'];

    protected function casts(): array
    {
        return [
            'assunto_cifrado' => 'encrypted',
            'relato_cifrado' => 'encrypted',
            'contato_cifrado' => 'encrypted',
            'versao' => 'integer',
            'recebida_em' => InstanteUtc::class,
        ];
    }

    /** @return HasMany<EventoOutbox, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoOutbox::class, 'solicitacao_id');
    }
}
