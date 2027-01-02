<?php

namespace App\Console\Commands;

use App\Funcionalidades\Identidade\CustodiaIndisponivelException;
use App\Funcionalidades\Identidade\PrepararCustodia as Servico;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class PrepararCustodia extends Command
{
    protected $signature = 'contingencia:preparar
        {--usuario= : E-mail da conta pessoal do responsável pela contingência}
        {--acao=preparar : preparar|rotacionar|recuperar|prontidao}
        {--custodia= : ID da custódia existente (rotacionar/recuperar)}
        {--cofre= : Referência opaca do cofre (sem segredo)}
        {--metodo=totp_sintetico : Método de fator homologado em D7}
        {--motivo= : Motivo institucional}';

    protected $description = 'Custódia da contingência (D7): preparar, rotacionar, recuperar e verificar prontidão (sem imprimir segredos)';

    public function handle(Servico $servico, RegistrarAuditoria $auditoria): int
    {
        $acao = trim((string) $this->option('acao'));
        if ($acao === 'prontidao') {
            $prontidao = $servico->prontidao();
            $this->line('Contingência habilitada: '.($prontidao['habilitada'] ? 'sim' : 'não'));
            foreach ($prontidao['pendencias'] as $pendencia) {
                $this->line('Pendência: '.$pendencia);
            }

            return self::SUCCESS;
        }
        if (! in_array($acao, ['preparar', 'rotacionar', 'recuperar'], true)) {
            $this->error('Ação inválida (use preparar, rotacionar, recuperar ou prontidao).');

            return self::FAILURE;
        }

        $email = trim((string) $this->option('usuario'));
        $usuario = $email !== '' ? Usuario::query()->where('email', $email)->first() : null;
        if (! $usuario instanceof Usuario) {
            $this->error('Conta pessoal não encontrada; informe --usuario com o e-mail da conta.');

            return self::FAILURE;
        }

        try {
            Gate::forUser($usuario)->authorize('custodia');
        } catch (AuthorizationException) {
            $this->registrarNegacao($auditoria, $usuario);
            $this->error('Operador sem autoridade de custódia (D7); operação negada.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Procedimento exige terminal interativo com reautenticação pessoal; nenhum segredo é aceito por argumento.');

            return self::FAILURE;
        }

        $motivo = trim((string) $this->option('motivo'));
        if ($motivo === '') {
            $this->error('Informe --motivo.');

            return self::FAILURE;
        }

        $senha = (string) $this->secret('Senha pessoal para reautenticação');
        if ($senha === '' || ! Hash::check($senha, (string) $usuario->password)) {
            $this->registrarNegacao($auditoria, $usuario);
            $this->error('Reautenticação pessoal falhou; operação negada.');

            return self::FAILURE;
        }

        $confirmou = $this->confirm('Confirma a operação de custódia (D7)?', false);
        if (! $confirmou) {
            $this->registrarNegacao($auditoria, $usuario);
            $this->error('Operação cancelada pelo operador.');

            return self::FAILURE;
        }

        $fator = (string) $this->secret('Fator do método homologado (oculto)');

        try {
            if ($acao === 'preparar') {
                $custodia = $servico->preparar(
                    $usuario,
                    (string) $this->option('cofre'),
                    (string) $this->option('metodo'),
                    $fator,
                    $motivo,
                    true,
                );
                $this->info('Custódia preparada: ID #'.$custodia->getKey().', versão '.$custodia->versao.', estado '.$custodia->estado.'. Nenhum segredo foi exibido ou persistido.');
            } elseif ($acao === 'rotacionar') {
                $custodia = $servico->rotacionar((int) $this->option('custodia'), $usuario, $fator, $motivo, true);
                $this->info('Custódia rotacionada: ID #'.$custodia->getKey().', versão '.$custodia->versao.'. Material anterior rejeitado.');
            } else {
                $prova = (string) $this->secret('Prova independente de recuperação (oculto)');
                $nova = $servico->recuperar((int) $this->option('custodia'), $usuario, $prova, $fator, $motivo, true);
                $this->info('Custódia recuperada: ID #'.$nova->getKey().', versão '.$nova->versao.'; material comprometido revogado.');
            }
        } catch (CustodiaIndisponivelException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (AuthorizationException) {
            $this->registrarNegacao($auditoria, $usuario);
            $this->error('Operador sem autoridade de custódia (D7); operação negada.');

            return self::FAILURE;
        } catch (\InvalidArgumentException $e) {
            $this->registrarNegacao($auditoria, $usuario);
            $this->error('Operação de custódia recusada: '.$e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->registrarNegacao($auditoria, $usuario);
            $this->error('Operação de custódia recusada (falha interna); nada foi habilitado.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function registrarNegacao(RegistrarAuditoria $auditoria, Usuario $usuario): void
    {
        try {
            $auditoria->registrar([
                'usuario_id' => $usuario->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'cli',
                'modulo' => 'identidade',
                'acao' => 'custodia.acesso.negado',
                'entidade' => 'custodias',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
