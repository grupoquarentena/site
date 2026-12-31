<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Contrato reutilizável de retificação de registro oficial enviado (AC-04).
 * Não concede autorização genérica: o dono da fonte autoriza o ator; aqui exige-se motivo não vazio
 * e grava versão/antes/depois/razão/autor/trilha na mesma transação.
 */
class RetificarRegistro
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /**
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $depois
     */
    public function retificar(string $entidade, string $entidadeId, array $antes, array $depois, string $motivo, Usuario $ator, ?callable $aplicar = null): mixed
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da retificação oficial.');
        }

        return DB::transaction(function () use ($entidade, $entidadeId, $antes, $depois, $motivo, $ator, $aplicar): mixed {
            // Aplica a versão na fonte concreta dentro da mesma transação (rollback junto se a trilha falhar).
            $resultado = $aplicar !== null ? $aplicar($antes, $depois) : null;
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'auditoria',
                'acao' => 'registro.retificado',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => mb_substr($entidade, 0, 60),
                'entidade_id' => mb_substr($entidadeId, 0, 60),
                'antes' => $antes,
                'depois' => $depois,
            ]);

            return $resultado;
        });
    }
}
