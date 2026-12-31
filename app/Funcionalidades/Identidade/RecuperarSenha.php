<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RecuperarSenha
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly InvalidarAutenticacao $invalidacao,
        private readonly Capacidades $capacidades,
    ) {}

    public function redefinir(
        int $usuarioId,
        string $novaSenha,
        string $motivo,
        bool $destinatarioConfirmado,
        int $revisaoEsperada,
        Usuario $ator,
    ): Usuario {
        if (! config('identidade.contas_habilitadas', false)) {
            throw new ContaIndisponivelException('Recuperação de senha indisponível até a decisão institucional D3 (entrega e ativação de credenciais).');
        }
        if (mb_strlen($novaSenha) < 12) {
            throw new \InvalidArgumentException('A nova senha deve ter no mínimo 12 caracteres.');
        }
        if (strlen($novaSenha) > 72) {
            throw new \InvalidArgumentException('A nova senha deve ter no máximo 72 bytes UTF-8.');
        }
        if (trim($motivo) === '') {
            throw new \InvalidArgumentException('Informe o motivo da recuperação.');
        }
        if (! $destinatarioConfirmado) {
            throw new \InvalidArgumentException('Confirme a identidade do destinatário antes de redefinir a senha.');
        }

        return DB::transaction(function () use ($usuarioId, $novaSenha, $motivo, $revisaoEsperada, $ator): Usuario {
            $ator = $this->exigirAutoridadeVigente($ator);
            $conta = Usuario::query()->lockForUpdate()->find($usuarioId);
            if (! $conta instanceof Usuario) {
                throw new \InvalidArgumentException('Conta inexistente.');
            }
            $pessoa = Pessoa::query()->lockForUpdate()->find($conta->pessoa_id);
            if (! $pessoa instanceof Pessoa || ! $pessoa->ativo || ! $conta->ativo) {
                throw new \InvalidArgumentException('Conta ou pessoa inativa não pode ser recuperada por este fluxo.');
            }
            if ((int) $conta->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('A conta foi alterada por outra operação. Recarregue antes de redefinir.');
            }
            if (Hash::check($novaSenha, (string) $conta->getAttribute('password'))) {
                throw new \InvalidArgumentException('A nova senha deve ser diferente da senha atual.');
            }

            $antes = ['revisao' => (int) $conta->revisao, 'versao_autenticacao' => (int) $conta->versao_autenticacao];
            $conta->forceFill(['password' => $novaSenha, 'revisao' => (int) $conta->revisao + 1])->save();
            $this->invalidacao->invalidarDaPessoa($conta->pessoa_id);
            DB::table('password_reset_tokens')->where('email', (string) $conta->getAttribute('email'))->delete();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'senha.redefinida',
                'justificativa' => mb_substr(trim($motivo), 0, 200),
                'entidade' => 'usuarios',
                'entidade_id' => (string) $conta->getKey(),
                'antes' => $antes,
                'depois' => ['revisao' => (int) $conta->revisao, 'sessoes_invalidadas' => true],
            ]);

            return $conta->refresh();
        });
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
}
