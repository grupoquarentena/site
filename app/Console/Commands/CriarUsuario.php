<?php

namespace App\Console\Commands;

use App\Funcionalidades\Comunicacao\EnviarEmail;
use App\Funcionalidades\Identidade\InicializarMesa as InicializarMesaServico;
use App\Funcionalidades\Identidade\ProvisionamentoEncerradoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Mail\CredencialInicialMail;
use App\Models\Inicializacao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CriarUsuario extends Command
{
    protected $signature = 'usuario:criar {email : E-mail pessoal} {--pessoa= : ID de pessoa existente} {--nome= : Nome exibido para pessoa nova}';

    protected $description = 'Cria conta humana vinculada a pessoa, sem permissão de encargo automática';

    public function handle(RegistrarAuditoria $auditoria, EnviarEmail $enviarEmail): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $opcaoPessoa = $this->option('pessoa');
        $temPessoa = $opcaoPessoa !== null && $opcaoPessoa !== '';

        // "0" e valores inválidos não podem ser tratados como ausência da opção.
        if ($temPessoa && (! ctype_digit((string) $opcaoPessoa) || (int) $opcaoPessoa < 1)) {
            $this->error('Informe um ID positivo de pessoa existente.');

            return self::FAILURE;
        }
        $pessoaId = $temPessoa ? (int) $opcaoPessoa : null;

        if ($temPessoa && ! Pessoa::query()->whereKey($pessoaId)->where('ativo', true)->exists()) {
            $this->error('Pessoa existente e ativa não encontrada.');

            return self::FAILURE;
        }
        if ($temPessoa && Pessoa::query()->whereKey($pessoaId)->whereHas('usuario')->exists()) {
            $this->error('Essa pessoa já possui conta pessoal.');

            return self::FAILURE;
        }

        $nome = $temPessoa ? null : trim((string) ($this->option('nome') ?? $this->ask('Primeiro nome ou apelido da pessoa')));
        $dados = ['email' => $email];
        if (! $temPessoa) {
            $dados['nome'] = $nome;
        }

        $validator = Validator::make($dados, [
            'email' => ['required', 'email', 'max:254', 'unique:usuarios,email'],
            'nome' => [$temPessoa ? 'nullable' : 'required', 'string', 'min:2', 'max:150'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        $senhaInicial = Str::password(24, true, true, false, false);

        try {
            $usuario = DB::transaction(function () use ($email, $senhaInicial, $nome, $pessoaId, $auditoria): Usuario {
                // Mesma serialização global do procedimento inaugural: após o consumo, o provisionamento fecha.
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('select pg_advisory_xact_lock(?)', [InicializarMesaServico::LOCK_KEY]);
                }
                if (Inicializacao::query()->exists()) {
                    throw new ProvisionamentoEncerradoException('Provisionamento encerrado após a inicialização da Mesa.');
                }

                $pessoa = $pessoaId !== null
                    ? Pessoa::query()->lockForUpdate()->find($pessoaId)
                    : null;
                if ($pessoaId !== null && (! $pessoa instanceof Pessoa || ! $pessoa->ativo)) {
                    throw new ProvisionamentoEncerradoException('Pessoa existente e ativa não encontrada.');
                }
                if (! $pessoa instanceof Pessoa) {
                    $pessoa = Pessoa::query()->create(['nome_exibicao' => $nome, 'ativo' => true]);
                }

                $usuario = Usuario::query()->create([
                    'pessoa_id' => $pessoa->id,
                    'email' => $email,
                    'password' => $senhaInicial,
                    'ativo' => false,
                    'pendente_ativacao' => true,
                ]);
                $usuario->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
                $auditoria->registrar([
                    'ator_tipo' => 'sistema',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'console',
                    'modulo' => 'identidade',
                    'acao' => 'conta.criada',
                    'entidade' => 'usuarios',
                    'entidade_id' => (string) $usuario->getKey(),
                    'depois' => ['pessoa_id' => (int) $pessoa->id, 'ativo' => false, 'pendente_ativacao' => true, 'revisao' => 1],
                ]);

                return $usuario->load('pessoa');
            });
        } catch (ProvisionamentoEncerradoException $e) {
            try {
                $auditoria->registrar([
                    'ator_tipo' => 'sistema',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'console',
                    'modulo' => 'identidade',
                    'acao' => 'usuario.criacao.recusada',
                    'justificativa' => $e->getMessage(),
                ]);
            } catch (\Throwable) {
                // A recusa não depende da trilha.
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        try {
            $enviarEmail->enviar(
                (string) $usuario->getAttribute('email'),
                new CredencialInicialMail(
                    (string) ($usuario->pessoa()->value('nome_exibicao') ?? ''),
                    (string) $usuario->getAttribute('email'),
                    $senhaInicial,
                ),
            );
        } catch (\Throwable $e) {
            $this->error('Conta criada pendente de ativação: falha ao enviar a credencial por e-mail (SMTP).');
            $auditoria->registrar([
                'usuario_id' => null,
                'ator_tipo' => 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'console',
                'modulo' => 'identidade',
                'acao' => 'conta.email.falhou',
                'entidade' => 'usuarios',
                'entidade_id' => (string) $usuario->getKey(),
                'depois' => ['erro' => $e::class],
            ]);

            return self::FAILURE;
        }

        DB::transaction(function () use ($usuario, $auditoria): void {
            $atual = Usuario::query()->lockForUpdate()->find($usuario->getKey());
            if ($atual instanceof Usuario && $atual->pendente_ativacao && (int) $atual->revisao === 1) {
                $antes = ['ativo' => false, 'pendente_ativacao' => true, 'revisao' => 1];
                $atual->forceFill(['ativo' => true, 'pendente_ativacao' => false])->save();
                $auditoria->registrar([
                    'ator_tipo' => 'sistema',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'console',
                    'modulo' => 'identidade',
                    'acao' => 'conta.credencial_entregue',
                    'entidade' => 'usuarios',
                    'entidade_id' => (string) $atual->getKey(),
                    'antes' => $antes,
                    'depois' => ['ativo' => true, 'pendente_ativacao' => false, 'revisao' => (int) $atual->revisao],
                ]);
            }
        });
        $this->info('Conta pessoal criada; senha inicial aleatória enviada por e-mail, sem permissão institucional automática.');

        return self::SUCCESS;
    }
}
