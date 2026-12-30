<?php

namespace App\Funcionalidades\Identidade;

use App\Funcionalidades\Servico\Vigencia;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Inicializacao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class InicializarMesa
{
    /** Lock transacional global — independente de argumentos (PostgreSQL advisory lock). */
    public const LOCK_KEY = 2026123001;

    /** @var array<string, string> */
    public const ENCARGOS = [
        'CG' => 'Coordenador Geral',
        'SG' => 'Secretário Geral',
    ];

    public function __construct(
        private readonly VerificarProva $verificarProva,
        private readonly RegistrarAuditoria $auditoria,
        private readonly Reautenticacao $reautenticacao,
    ) {}

    /**
     * @param  array{operador_id: int, beneficiario_id: int, encargo: string, inicio: string, termino: string, motivo: string, prova: string, token: string}  $entrada
     */
    public function executar(array $entrada): ResultadoInicializacao
    {
        $correlacao = (string) Str::uuid();
        $operador = Usuario::query()->find($entrada['operador_id']);

        try {
            $this->reautenticacao->consumir($entrada['token'], $entrada['operador_id']);
            $prova = $this->verificarProva->verificar($entrada['prova']);
            $this->conferirEntrada($entrada, $prova, $operador);
        } catch (ProvaInvalidaException|ReautenticacaoRecusadaException $e) {
            $this->registrarRecusa('mesa.inicializacao.recusada', $e->getMessage(), $operador?->id, $correlacao);

            throw $e;
        }

        $estado = EstadoInstalacao::atual();
        try {
            $estado->exigirNaoInicializada();
        } catch (InicializacaoRecusadaException|EstadoInstalacaoException $e) {
            $this->registrarRecusa('mesa.inicializacao.recusada', $e->getMessage(), $operador?->id, $correlacao);

            throw $e;
        }

        $inicio = Vigencia::inicioCivil($entrada['inicio']);
        $termino = Vigencia::terminoExclusivo($entrada['termino']);
        $reserva = null;
        $resultado = null;

        DB::beginTransaction();
        try {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(?)', [self::LOCK_KEY]);
            }

            // Reconfere a prova sob a região crítica (janela de validade pode ter expirado).
            $reverificada = $this->verificarProva->verificar($entrada['prova']);
            if ($reverificada->digest !== $prova->digest) {
                throw new ProvaInvalidaException('Prova divergente durante a operação.');
            }

            if (Inicializacao::query()->exists()) {
                throw new InicializacaoRecusadaException('Inicialização já consumida para esta instalação.');
            }

            $operador = Usuario::query()->lockForUpdate()->find($entrada['operador_id']);
            $beneficiario = Pessoa::query()->lockForUpdate()->find($entrada['beneficiario_id']);
            $pessoaOperador = $operador instanceof Usuario
                ? Pessoa::query()->lockForUpdate()->find($operador->pessoa_id)
                : null;
            if (! $operador instanceof Usuario || ! $operador->ativo || ! $pessoaOperador instanceof Pessoa || ! $pessoaOperador->ativo) {
                throw new InicializacaoRecusadaException('Operador inexistente ou inativo.');
            }
            if (! $beneficiario instanceof Pessoa || ! $beneficiario->ativo) {
                throw new InicializacaoRecusadaException('Beneficiário inexistente ou inativo.');
            }
            $contaBeneficiario = Usuario::query()->where('pessoa_id', $beneficiario->id)->first();
            if (! $contaBeneficiario instanceof Usuario || ! $contaBeneficiario->ativo) {
                throw new InicializacaoRecusadaException('Beneficiário sem conta pessoal ativa.');
            }

            $encargo = Encargo::query()->where('codigo', $prova->encargo)->lockForUpdate()->first();
            if (! $encargo instanceof Encargo) {
                $encargo = Encargo::query()->create([
                    'codigo' => $prova->encargo,
                    'nome' => self::ENCARGOS[$prova->encargo],
                    'tipo' => 'mesa',
                    'ativo' => true,
                ]);
                $this->auditoria->registrar([
                    'usuario_id' => $operador->id,
                    'ator_tipo' => 'usuario',
                    'correlacao_id' => $correlacao,
                    'origem' => 'console',
                    'modulo' => 'servico',
                    'acao' => 'encargo.criado',
                    'entidade' => 'encargos',
                    'entidade_id' => (string) $encargo->id,
                    'depois' => ['codigo' => $encargo->codigo, 'nome' => $encargo->nome],
                ]);
            } elseif (! $encargo->ativo) {
                throw new InicializacaoRecusadaException('Encargo inativo.');
            }

            $designacao = DesignacaoServico::query()->create([
                'pessoa_id' => $beneficiario->id,
                'encargo_id' => $encargo->id,
                'inicio' => $inicio,
                'termino' => $termino,
                'status' => 'ativo',
            ]);

            $auditoria = $this->auditoria->registrar([
                'usuario_id' => $operador->id,
                'ator_tipo' => 'usuario',
                'correlacao_id' => $correlacao,
                'origem' => 'console',
                'modulo' => 'identidade',
                'justificativa' => $prova->motivo,
                'acao' => 'mesa.inicializada',
                'entidade' => 'designacoes_servico',
                'entidade_id' => (string) $designacao->id,
                'depois' => [
                    'designacao_id' => $designacao->id,
                    'pessoa_id' => $beneficiario->id,
                    'encargo' => $prova->encargo,
                    'inicio' => $prova->inicio,
                    'termino' => $prova->termino,
                    'aprovador' => $prova->aprovador,
                    'referencia' => $prova->referencia,
                    'prova_id' => $prova->provaId,
                    'digest' => $prova->digest,
                ],
            ]);

            $reserva = $estado->reservar($prova->provaId, $correlacao);

            $inicializacao = Inicializacao::query()->create([
                'instalacao_id' => $prova->instalacaoId,
                'singleton' => true,
                'prova_id' => $prova->provaId,
                'consumida_em' => now('UTC'),
                'operador_id' => $operador->id,
                'beneficiario_id' => $beneficiario->id,
                'designacao_id' => $designacao->id,
                'auditoria_id' => $auditoria->id,
                'aprovador' => $prova->aprovador,
                'referencia' => $prova->referencia,
                'digest' => $prova->digest,
            ]);

            DB::commit();
            $resultado = new ResultadoInicializacao($designacao->id, $inicializacao->id, $auditoria->id, $correlacao);
        } catch (Throwable $e) {
            $rollbackConfirmado = false;
            if (DB::transactionLevel() > 0) {
                try {
                    DB::rollBack();
                    $rollbackConfirmado = true;
                } catch (Throwable) {
                    $rollbackConfirmado = false;
                }
            } else {
                $rollbackConfirmado = true;
            }
            if ($reserva !== null && $rollbackConfirmado) {
                try {
                    $estado->liberarReserva($reserva);
                } catch (Throwable) {
                    // Reserva permanece: próximo comando falha fechado até reconciliação.
                }
            }
            $this->registrarRecusa('mesa.inicializacao.falhou', 'Falha durante a transação; nenhuma concessão efetivada.', $entrada['operador_id'], $correlacao);

            throw $e;
        }

        $estado->confirmar($reserva, [
            'prova_id' => $prova->provaId,
            'correlacao_id' => $correlacao,
            'designacao_id' => $resultado->designacaoId,
            'consumida_em' => now('UTC')->toIso8601String(),
        ]);

        return $resultado;
    }

    /**
     * @param  array{operador_id: int, beneficiario_id: int, encargo: string, inicio: string, termino: string, motivo: string, prova: string, token: string}  $entrada
     */
    private function conferirEntrada(array $entrada, ProvaVerificada $prova, ?Usuario $operador): void
    {
        if ($prova->operadorId !== $entrada['operador_id']
            || $prova->beneficiarioId !== $entrada['beneficiario_id']
            || $prova->encargo !== $entrada['encargo']
            || $prova->inicio !== $entrada['inicio']
            || $prova->termino !== $entrada['termino']
            || $prova->motivo !== $entrada['motivo']) {
            throw new ProvaInvalidaException('Prova não corresponde à operação informada.');
        }
        if (! in_array($prova->encargo, array_keys(self::ENCARGOS), true)) {
            throw new ProvaInvalidaException('Encargo da prova fora de CG/SG.');
        }
        if (! Vigencia::dataCivilValida($prova->inicio) || ! Vigencia::dataCivilValida($prova->termino) || $prova->inicio > $prova->termino) {
            throw new ProvaInvalidaException('Período da prova inválido.');
        }

        $beneficiario = Pessoa::query()->find($prova->beneficiarioId);
        $autoconcessao = $operador !== null && $beneficiario !== null && $operador->pessoa_id === $beneficiario->id;
        if ($autoconcessao) {
            $aprovador = mb_strtolower(trim($prova->aprovador));
            $nomes = [mb_strtolower(trim((string) $operador->pessoa->nome_exibicao)), mb_strtolower(trim($beneficiario->nome_exibicao))];
            if ($aprovador === '' || in_array($aprovador, $nomes, true)) {
                throw new ProvaInvalidaException('Autoconcessão exige aprovador independente identificado.');
            }
        }
    }

    private function registrarRecusa(string $acao, string $motivo, ?int $usuarioId, string $correlacao): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => null,
                'ator_tipo' => 'sistema',
                'ator_referencia' => $usuarioId !== null ? 'operador_alegado:'.$usuarioId : null,
                'correlacao_id' => $correlacao,
                'origem' => 'console',
                'modulo' => 'identidade',
                'acao' => $acao,
                'justificativa' => $motivo,
            ]);
        } catch (Throwable) {
            // Falha ao registrar recusa não pode mascarar a negação original.
        }
    }
}
