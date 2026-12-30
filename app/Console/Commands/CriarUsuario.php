<?php

namespace App\Console\Commands;

use App\Funcionalidades\Identidade\InicializarMesa as InicializarMesaServico;
use App\Funcionalidades\Identidade\ProvisionamentoEncerradoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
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

    public function handle(RegistrarAuditoria $auditoria): int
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
        // A senha só é fornecida em prompt oculto, nunca por argumento de linha de comando.
        $senha = (string) $this->secret('Senha de acesso (mínimo 12 caracteres)');
        if (strlen($senha) > 72) {
            $this->error('Senha deve ter no máximo 72 bytes UTF-8 (limite bcrypt).');

            return self::FAILURE;
        }
        $dados = ['email' => $email, 'senha' => $senha];
        if (! $temPessoa) {
            $dados['nome'] = $nome;
        }

        $validator = Validator::make($dados, [
            'email' => ['required', 'email', 'max:254', 'unique:usuarios,email'],
            'senha' => ['required', 'string', 'min:12'],
            'nome' => [$temPessoa ? 'nullable' : 'required', 'string', 'min:2', 'max:150'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($email, $senha, $nome, $pessoaId): void {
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

                Usuario::query()->create([
                    'pessoa_id' => $pessoa->id,
                    'email' => $email,
                    'password' => $senha,
                    'ativo' => true,
                ]);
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
        $this->info('Conta pessoal criada, sem permissão institucional automática.');

        return self::SUCCESS;
    }
}
