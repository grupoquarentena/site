<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Reautenticação pessoal do operador: senha conferida (hash) e emitido um token
 * de uso único de curta duração para o serviço inaugural consumir.
 */
class Reautenticacao
{
    private const TTL_SEGUNDOS = 120;

    public function emitir(Usuario $usuario, string $senha): string
    {
        if ($senha === ''
            || ! Hash::check($senha, (string) $usuario->getAttribute('password'))
            || ! $usuario->ativo
            || ! $usuario->pessoa?->ativo) {
            throw new ReautenticacaoRecusadaException('Reautenticação recusada.');
        }

        $token = bin2hex(random_bytes(24));
        Cache::put('reauth:'.$token, [
            'usuario_id' => $usuario->id,
            'expira_em' => now()->addSeconds(self::TTL_SEGUNDOS)->timestamp,
        ], self::TTL_SEGUNDOS);

        return $token;
    }

    public function consumir(string $token, int $usuarioId): void
    {
        $dados = Cache::pull('reauth:'.$token);
        if (! is_array($dados) || ($dados['usuario_id'] ?? null) !== $usuarioId) {
            throw new ReautenticacaoRecusadaException('Reautenticação inválida ou expirada.');
        }
        if (($dados['expira_em'] ?? 0) < now()->timestamp) {
            throw new ReautenticacaoRecusadaException('Reautenticação expirada.');
        }
    }
}
