<?php

namespace App\Funcionalidades\Identidade;

use App\Funcionalidades\Comunicacao\EnviarEmail;
use App\Mail\CredencialInicialMail;
use App\Models\DesignacaoServico;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class GerirConta
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly InvalidarAutenticacao $invalidacao,
        private readonly Capacidades $capacidades,
        private readonly EnviarEmail $email,
    ) {}

    public function criar(int $pessoaId, string $email, Usuario $ator): Usuario
    {
        if (! config('identidade.contas_habilitadas', true)) {
            throw new ContaIndisponivelException('Criação de conta indisponível por configuração operacional (D3).');
        }
        $email = mb_strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
            throw new \InvalidArgumentException('Informe um e-mail pessoal válido.');
        }
        $senhaInicial = Str::password(24, true, true, false, false);
        if (mb_strlen($senhaInicial) < 12 || strlen($senhaInicial) > 72) {
            throw new \RuntimeException('Não foi possível gerar senha inicial dentro da política.');
        }

        try {
            $conta = DB::transaction(function () use ($pessoaId, $email, $senhaInicial, $ator): Usuario {
                $ator = $this->exigirAutoridadeVigente($ator);
                $pessoa = Pessoa::query()->lockForUpdate()->find($pessoaId);
                if (! $pessoa instanceof Pessoa || ! $pessoa->ativo) {
                    throw new \InvalidArgumentException('Pessoa existente e ativa não encontrada.');
                }
                if (Usuario::query()->where('pessoa_id', $pessoa->getKey())->exists()) {
                    throw new ContaConflitanteException('Essa pessoa já possui conta pessoal. Encaminhe para a conta existente.');
                }
                if (Usuario::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    throw new ContaConflitanteException('E-mail indisponível para cadastro.');
                }

                $conta = Usuario::query()->create([
                    'pessoa_id' => $pessoa->getKey(),
                    'email' => $email,
                    'password' => $senhaInicial,
                    'ativo' => false,
                    'pendente_ativacao' => true,
                ]);
                $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

                $this->auditoria->registrar([
                    'usuario_id' => $ator->getKey(),
                    'ator_tipo' => 'usuario',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'web',
                    'modulo' => 'identidade',
                    'acao' => 'conta.criada',
                    'entidade' => 'usuarios',
                    'entidade_id' => (string) $conta->getKey(),
                    'depois' => ['pessoa_id' => $pessoa->getKey(), 'ativo' => false, 'pendente_ativacao' => true, 'revisao' => 1],
                ]);

                return $conta;
            });
        } catch (QueryException $e) {
            if ($this->ehColisaoDeUnicidade($e)) {
                throw new ContaConflitanteException('Já existe conta para esta pessoa ou e-mail (conflito concorrente).', 0, $e);
            }

            throw $e;
        }

        return $this->entregarCredencial($conta->refresh(), $ator, $senhaInicial, 1);
    }

    public function reenviarCredencial(int $usuarioId, Usuario $ator): Usuario
    {
        if (! config('identidade.contas_habilitadas', true)) {
            throw new ContaIndisponivelException('Reenvio de credencial indisponível por configuração operacional (D3).');
        }
        $senhaInicial = Str::password(24, true, true, false, false);
        if (mb_strlen($senhaInicial) < 12 || strlen($senhaInicial) > 72) {
            throw new \RuntimeException('Não foi possível gerar senha inicial dentro da política.');
        }

        // O lock da conta permanece até o envio/ativação: reenvios concorrentes são serializados.
        return DB::transaction(function () use ($usuarioId, $senhaInicial, $ator): Usuario {
            $ator = $this->exigirAutoridadeVigente($ator);
            $conta = Usuario::query()->lockForUpdate()->find($usuarioId);
            if (! $conta instanceof Usuario || ! $conta->pendente_ativacao || $conta->ativo) {
                throw new \InvalidArgumentException('Somente conta pendente de ativação pode ter a credencial reenviada.');
            }
            $pessoa = Pessoa::query()->lockForUpdate()->find($conta->pessoa_id);
            if (! $pessoa instanceof Pessoa || ! $pessoa->ativo) {
                throw new \InvalidArgumentException('Pessoa inativa não pode receber credencial.');
            }
            $antes = ['revisao' => (int) $conta->revisao, 'pendente_ativacao' => true];
            $conta->forceFill(['password' => $senhaInicial, 'revisao' => (int) $conta->revisao + 1])->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'conta.credencial_reenviada',
                'entidade' => 'usuarios',
                'entidade_id' => (string) $conta->getKey(),
                'antes' => $antes,
                'depois' => ['revisao' => (int) $conta->revisao, 'pendente_ativacao' => true],
            ]);

            return $this->entregarCredencial($conta->refresh(), $ator, $senhaInicial, (int) $conta->revisao);
        });
    }

    private function entregarCredencial(Usuario $conta, Usuario $ator, string $senhaInicial, int $revisaoEsperada): Usuario
    {
        $email = (string) $conta->getAttribute('email');
        $nome = (string) ($conta->pessoa()->value('nome_exibicao') ?? '');
        try {
            $this->email->enviar(
                $email,
                new CredencialInicialMail($nome, $email, $senhaInicial),
            );
        } catch (\Throwable $e) {
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'conta.email.falhou',
                'entidade' => 'usuarios',
                'entidade_id' => (string) $conta->getKey(),
                'depois' => ['conta_id' => (int) $conta->getKey(), 'erro' => $e::class],
            ]);

            return $conta->refresh();
        }

        return DB::transaction(function () use ($conta, $ator, $senhaInicial, $revisaoEsperada): Usuario {
            $atual = Usuario::query()->lockForUpdate()->find($conta->getKey());
            if (! $atual instanceof Usuario
                || ! $atual->pendente_ativacao
                || (int) $atual->revisao !== $revisaoEsperada
                || ! Hash::check($senhaInicial, (string) $atual->getRawOriginal('password'))) {
                return $atual instanceof Usuario ? $atual->refresh() : $conta;
            }
            $antes = ['ativo' => (bool) $atual->ativo, 'pendente_ativacao' => (bool) $atual->pendente_ativacao, 'revisao' => (int) $atual->revisao];
            $atual->forceFill(['ativo' => true, 'pendente_ativacao' => false])->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'conta.credencial_entregue',
                'entidade' => 'usuarios',
                'entidade_id' => (string) $atual->getKey(),
                'antes' => $antes,
                'depois' => ['ativo' => true, 'pendente_ativacao' => false, 'revisao' => (int) $atual->revisao],
            ]);

            return $atual->refresh();
        });
    }

    public function alterarAtividade(int $usuarioId, bool $ativo, int $revisaoEsperada, ?string $motivo, Usuario $ator, bool $confirmouPerda = false): Usuario
    {
        return DB::transaction(function () use ($usuarioId, $ativo, $revisaoEsperada, $motivo, $ator, $confirmouPerda): Usuario {
            $ator = $this->exigirAutoridadeVigente($ator);
            $conta = Usuario::query()->lockForUpdate()->find($usuarioId);
            if (! $conta instanceof Usuario) {
                throw new \InvalidArgumentException('Conta inexistente.');
            }
            if ((int) $conta->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('A conta foi alterada por outra operação. Recarregue antes de salvar.');
            }

            $inativando = $conta->ativo && ! $ativo;
            $reativando = ! $conta->ativo && $ativo;
            if ($inativando) {
                if (trim((string) $motivo) === '') {
                    throw new InativacaoSemMotivoException('Informe o motivo da desativação.');
                }
                if (! $confirmouPerda && $this->exigeConfirmacaoPerda($conta, $ator)) {
                    throw new ConfirmacaoPerdaNecessariaException('Esta desativação atinge a própria conta ou a última autoridade CG/SG vigente. Confirme a perda concreta de acesso.');
                }
            }
            if ($reativando) {
                if ($conta->pendente_ativacao) {
                    throw new \InvalidArgumentException('Conta pendente de ativação só pode ser ativada pelo envio/reenvio da credencial por e-mail.');
                }
                $pessoa = Pessoa::query()->lockForUpdate()->find($conta->pessoa_id);
                if (! $pessoa instanceof Pessoa || ! $pessoa->ativo) {
                    throw new \InvalidArgumentException('Pessoa inativa não pode ter a conta ativada.');
                }
            }

            $antes = ['ativo' => (bool) $conta->ativo, 'revisao' => (int) $conta->revisao, 'versao_autenticacao' => (int) $conta->versao_autenticacao];
            $conta->ativo = $ativo;
            $conta->revisao = $revisaoEsperada + 1;
            $conta->save();

            if ($inativando || $reativando) {
                $this->invalidacao->invalidarDaPessoa($conta->pessoa_id);
            }

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => $inativando ? 'conta.desativada' : ($reativando ? 'conta.reativada' : 'conta.atualizada'),
                'justificativa' => $inativando ? mb_substr(trim((string) $motivo), 0, 200) : null,
                'entidade' => 'usuarios',
                'entidade_id' => (string) $conta->getKey(),
                'antes' => $antes,
                'depois' => ['ativo' => (bool) $conta->ativo, 'revisao' => (int) $conta->revisao],
            ]);

            return $conta->refresh();
        });
    }

    private function ehColisaoDeUnicidade(QueryException $e): bool
    {
        $sqlstate = (string) ($e->errorInfo[0] ?? $e->getCode());
        if (in_array($sqlstate, ['23505', '23000'], true) || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            return true;
        }

        return str_contains(mb_strtolower($e->getMessage()), 'duplicate key');
    }

    private function exigirAutoridadeVigente(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id);
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    private function exigeConfirmacaoPerda(Usuario $conta, Usuario $ator): bool
    {
        if ($conta->getKey() === $ator->getKey() || $conta->pessoa_id === $ator->pessoa_id) {
            return true;
        }
        $agora = CarbonImmutable::now()->utc();
        $vigentes = fn () => DesignacaoServico::query()
            ->where('status', 'ativo')
            ->where('inicio', '<=', $agora)
            ->where('termino', '>', $agora)
            ->whereHas('encargo', fn ($q) => $q->whereIn('codigo', ['CG', 'SG']));

        $esta = $vigentes()->where('pessoa_id', $conta->pessoa_id)->exists();
        if (! $esta) {
            return false;
        }

        return ! $vigentes()->where('pessoa_id', '!=', $conta->pessoa_id)->exists();
    }
}
