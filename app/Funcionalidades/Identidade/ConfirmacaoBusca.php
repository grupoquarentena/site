<?php

namespace App\Funcionalidades\Identidade;

use Illuminate\Support\Facades\Cache;

/**
 * Confirmação de busca vinculada ao servidor: o token só existe após a busca
 * e carrega o hash do termo normalizado e a lista exata de IDs semelhantes exibida.
 */
class ConfirmacaoBusca
{
    private const TTL_SEGUNDOS = 600;

    /** @param list<int|string> $idsSemelhantes */
    public function emitir(string $termo, array $idsSemelhantes, int $usuarioId): string
    {
        $ids = array_map('intval', $idsSemelhantes);
        sort($ids);
        $token = bin2hex(random_bytes(16));
        Cache::put('busca:'.$token, [
            'termo' => NomeBusca::normalizar($termo),
            'ids' => implode(',', $ids),
            'usuario_id' => $usuarioId,
            'expira_em' => now()->addSeconds(self::TTL_SEGUNDOS)->timestamp,
        ], self::TTL_SEGUNDOS);

        return $token;
    }

    /** @return array{termo: string, ids: string, expira_em: int} */
    public function resgatar(string $token, int $usuarioId): array
    {
        $dados = Cache::pull('busca:'.$token);
        if (! is_array($dados) || ! isset($dados['termo'], $dados['ids'], $dados['usuario_id'], $dados['expira_em'])) {
            throw new SemelhancaNaoConfirmadaException('Refaça a busca e a confirmação antes de cadastrar.');
        }
        if ((int) $dados['usuario_id'] !== $usuarioId) {
            throw new SemelhancaNaoConfirmadaException('A confirmação da busca não pertence a este operador. Refaça a busca.');
        }
        if ((int) $dados['expira_em'] < now()->timestamp) {
            throw new SemelhancaNaoConfirmadaException('A confirmação da busca expirou. Refaça a busca.');
        }

        return ['termo' => (string) $dados['termo'], 'ids' => (string) $dados['ids'], 'expira_em' => (int) $dados['expira_em']];
    }
}
