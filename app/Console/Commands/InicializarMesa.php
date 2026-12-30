<?php

namespace App\Console\Commands;

use App\Funcionalidades\Identidade\EstadoInstalacaoException;
use App\Funcionalidades\Identidade\InicializacaoRecusadaException;
use App\Funcionalidades\Identidade\InicializarMesa as InicializarMesaServico;
use App\Funcionalidades\Identidade\ProvaInvalidaException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Inicializacao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class InicializarMesa extends Command
{
    protected $signature = 'mesa:inicializar
        {--operador= : ID da conta pessoal do operador}
        {--beneficiario= : ID da pessoa beneficiária}
        {--encargo= : CG ou SG}
        {--inicio= : Data civil inicial YYYY-MM-DD (America/Bahia)}
        {--termino= : Data civil final YYYY-MM-DD (America/Bahia)}
        {--motivo= : Motivo institucional}
        {--prova= : Caminho do arquivo JSON da prova independente assinada}';

    protected $description = 'Registra a primeira designação CG/SG com prova independente, reautenticação e trilha';

    public function handle(RegistrarAuditoria $auditoria, InicializarMesaServico $servico): int
    {
        $correlacao = (string) Str::uuid();
        $operadorId = $this->inteiroPositivo('operador');
        $beneficiarioId = $this->inteiroPositivo('beneficiario');
        $encargo = strtoupper(trim((string) $this->option('encargo')));
        $inicio = trim((string) $this->option('inicio'));
        $termino = trim((string) $this->option('termino'));
        $motivo = trim((string) $this->option('motivo'));
        $prova = trim((string) $this->option('prova'));

        if ($operadorId === null || $beneficiarioId === null || $encargo === '' || $inicio === '' || $termino === '' || $motivo === '' || $prova === '') {
            $this->error('Informe --operador, --beneficiario, --encargo, --inicio, --termino, --motivo e --prova.');

            return self::FAILURE;
        }

        $operador = Usuario::query()->find($operadorId);
        $beneficiario = Pessoa::query()->find($beneficiarioId);
        if (! $operador instanceof Usuario || ! $beneficiario instanceof Pessoa) {
            $this->error('Operador ou beneficiário não encontrado.');

            return self::FAILURE;
        }

        // Reautenticação sempre por prompt oculto e interativo; nunca por argumento ou ambiente.
        if (! $this->input->isInteractive()) {
            $this->registrar($auditoria, $correlacao, $operador->id, 'mesa.reautenticacao.recusada', 'Execução sem prompt interativo seguro.');

            return self::FAILURE;
        }

        try {
            Gate::forUser($operador)->authorize('inicializar', Inicializacao::class);
        } catch (AuthorizationException) {
            $this->registrar($auditoria, $correlacao, $operador->id, 'mesa.reautenticacao.recusada', 'Operador sem autoridade para o procedimento inaugural.');
            $this->error('Operador sem autoridade para o procedimento inaugural.');

            return self::FAILURE;
        }

        $conteudoProva = is_file($prova) ? file_get_contents($prova) : false;
        if ($conteudoProva === false) {
            $this->registrar($auditoria, $correlacao, $operador->id, 'mesa.inicializacao.recusada', 'Prova ausente ou ilegível.');
            $this->error('Prova independente ausente ou ilegível.');

            return self::FAILURE;
        }
        $dadosProva = json_decode($conteudoProva, true);
        $resumo = is_array($dadosProva) ? $dadosProva : [];

        $this->line('Operação a confirmar:');
        $this->line('  operador: #'.$operador->id.' ('.(string) $operador->getAttribute('email').')');
        $this->line('  beneficiário: #'.$beneficiario->id.' ('.$beneficiario->nome_exibicao.')');
        $this->line('  encargo: '.$encargo.' · início: '.$inicio.' · término: '.$termino);
        $this->line('  aprovador: '.(string) ($resumo['aprovador'] ?? '—').' · referência: '.(string) ($resumo['referencia'] ?? '—'));

        if (! $this->confirm('Confirma exatamente a operação autorizada pela prova?', false)) {
            $this->registrar($auditoria, $correlacao, $operador->id, 'mesa.reautenticacao.recusada', 'Confirmação da operação negada.');
            $this->error('Operação não confirmada.');

            return self::FAILURE;
        }

        $senha = (string) $this->secret('Senha do operador (reautenticação)');
        if ($senha === '' || ! Hash::check($senha, (string) $operador->password)) {
            $this->registrar($auditoria, $correlacao, $operador->id, 'mesa.reautenticacao.recusada', 'Senha ausente ou incorreta.');
            $this->error('Reautenticação recusada.');

            return self::FAILURE;
        }
        if (! $operador->ativo || ! $operador->pessoa?->ativo) {
            $this->registrar($auditoria, $correlacao, $operador->id, 'mesa.reautenticacao.recusada', 'Operador ou pessoa inativos.');
            $this->error('Reautenticação recusada.');

            return self::FAILURE;
        }

        try {
            $auditoria->registrar([
                'usuario_id' => $operador->id,
                'ator_tipo' => 'usuario',
                'correlacao_id' => $correlacao,
                'origem' => 'console',
                'modulo' => 'identidade',
                'acao' => 'mesa.reautenticacao.aceita',
            ]);
        } catch (Throwable) {
            $this->error('Não foi possível registrar a reautenticação; nenhuma concessão efetivada.');

            return self::FAILURE;
        }

        try {
            $resultado = $servico->executar([
                'operador_id' => $operador->id,
                'beneficiario_id' => $beneficiario->id,
                'encargo' => $encargo,
                'inicio' => $inicio,
                'termino' => $termino,
                'motivo' => $motivo,
                'prova' => $conteudoProva,
            ]);
        } catch (ProvaInvalidaException|InicializacaoRecusadaException|EstadoInstalacaoException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Falha ao inicializar a Mesa; nenhuma concessão efetivada.');

            return self::FAILURE;
        }

        $this->info('Mesa inicializada. Designação #'.$resultado->designacaoId.' · correlação '.$resultado->correlacaoId);

        return self::SUCCESS;
    }

    private function inteiroPositivo(string $opcao): ?int
    {
        $valor = (string) $this->option($opcao);
        if ($valor === '' || ! ctype_digit($valor) || (int) $valor < 1) {
            return null;
        }

        return (int) $valor;
    }

    private function registrar(RegistrarAuditoria $auditoria, string $correlacao, ?int $usuarioId, string $acao, string $motivo): void
    {
        try {
            $auditoria->registrar([
                'usuario_id' => $usuarioId,
                'ator_tipo' => $usuarioId !== null ? 'usuario' : 'sistema',
                'correlacao_id' => $correlacao,
                'origem' => 'console',
                'modulo' => 'identidade',
                'acao' => $acao,
                'justificativa' => $motivo,
            ]);
        } catch (Throwable) {
            // Auditoria de recusa não pode alterar a negativa.
        }
    }
}
