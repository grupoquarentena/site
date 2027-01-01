<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ContextoElevacao;
use App\Models\SolicitacaoAtendimento;
use App\Models\Usuario;

class SolicitacaoAtendimentoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->gestor($usuario) || $this->conferente($usuario);
    }

    public function view(Usuario $usuario, SolicitacaoAtendimento $solicitacao): bool
    {
        return $this->viewAny($usuario);
    }

    public function gerir(Usuario $usuario): bool
    {
        return $this->gestor($usuario);
    }

    public function conferir(Usuario $usuario): bool
    {
        return $this->conferente($usuario);
    }

    public function liberar(Usuario $usuario): bool
    {
        return $this->conferente($usuario);
    }

    public function verOriginal(Usuario $usuario): bool
    {
        return $this->conferente($usuario);
    }

    public function verContato(Usuario $usuario, SolicitacaoAtendimento $solicitacao): bool
    {
        if (! $this->gestor($usuario)) {
            return false;
        }
        if ((int) $solicitacao->responsavel_id !== (int) $usuario->getKey()) {
            return false;
        }

        return $solicitacao->getRawOriginal('contato_liberado_cifrado') !== null;
    }

    public function responder(Usuario $usuario, SolicitacaoAtendimento $solicitacao): bool
    {
        return $this->gestor($usuario) && (int) $solicitacao->responsavel_id === (int) $usuario->getKey();
    }

    private function gestor(Usuario $usuario): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        return $this->capacidades->pode((int) $usuario->pessoa_id, 'gestao_atendimento', null, 'gestao_completa');
    }

    /** Conferente pessoal legitimado: lista homologada, Coordenador do Kit vigente (CKI) ou elevação excepcional ativa. */
    public function conferente(Usuario $usuario): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        if (app()->bound(ContextoElevacao::class)
            && app(ContextoElevacao::class)->ativaParaPessoa((int) $usuario->pessoa_id)) {
            return true;
        }
        $lista = (array) config('triagem.conferentes', []);
        if (in_array((string) $usuario->getAttribute('email'), $lista, true)) {
            return true;
        }

        return $this->capacidades->temEncargoVigente((int) $usuario->pessoa_id, 'CKI');
    }
}
