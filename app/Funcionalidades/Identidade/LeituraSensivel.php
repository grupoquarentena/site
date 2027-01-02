<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Support\Str;

class LeituraSensivel
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /** Registra a leitura do detalhe da trilha antes da entrega (sem conteúdo; sem cascata recursiva). */
    public function registrarLeituraTrilha(Usuario $ator, int $auditoriaId, ?int $sessaoElevadaId = null): void
    {
        $this->auditoria->registrar([
            'usuario_id' => $ator->getKey(),
            'ator_tipo' => 'usuario',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => 'web',
            'modulo' => 'auditoria',
            'acao' => 'trilha.detalhe.lido',
            'entidade' => 'auditorias',
            'entidade_id' => (string) $auditoriaId,
            'justificativa' => 'detalhe',
            'tipo_acesso' => 'leitura_sensivel',
            'sessao_elevada_id' => $sessaoElevadaId,
        ]);
    }

    /** Registra a leitura autorizada de contatos antes da entrega (sem os valores). */
    public function registrarContato(Usuario $ator, Pessoa $pessoa, string $contexto = 'detalhe'): void
    {
        $this->auditoria->registrar([
            'usuario_id' => $ator->getKey(),
            'ator_tipo' => 'usuario',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => 'web',
            'modulo' => 'identidade',
            'acao' => 'pessoa.contato.revelado',
            'entidade' => 'pessoas',
            'entidade_id' => (string) $pessoa->getKey(),
            'justificativa' => $contexto,
            'tipo_acesso' => 'leitura_sensivel',
        ]);
    }
}
