<?php

namespace App\Policies;

use App\Funcionalidades\Integracoes\Legado\AutorizacaoLegadoException;
use App\Funcionalidades\Integracoes\Legado\DiagnosticoLegadoException;
use App\Funcionalidades\Integracoes\Legado\GuardaCaminhos;
use App\Funcionalidades\Integracoes\Legado\JsonCanonico;
use App\Funcionalidades\Integracoes\Legado\Redator;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Gate E3-A: autorização institucional verificável por operador, fonte, classe
 * e ação, sem exigir usuário autenticado nem mandato da aplicação.
 */
class DiagnosticoLegadoPolicy
{
    /**
     * @param  list<string>  $raizesProibidas
     * @return array{autorizacao_id: string, operador_ref: string, aprovador_ref: string, fonte_id: string, classe_acesso: string, acao: string, prova_hash: string}
     */
    public function autorizar(
        string $operadorRef,
        string $acao,
        string $fonteId,
        string $classeAcesso,
        string $caminhoAutorizacoes,
        array $raizesProibidas = [],
        ?CarbonImmutable $agora = null,
        ?string $metadadosSha256 = null,
        ?string $pacoteSha256 = null,
        ?string $aceiteHash = null,
    ): array {
        $agora ??= CarbonImmutable::now('UTC');
        try {
            $caminho = $this->validarRegistro($caminhoAutorizacoes, $raizesProibidas);
            try {
                $leitura = GuardaCaminhos::lerArquivoEstavel($caminho, 1024 * 1024);
            } catch (DiagnosticoLegadoException) {
                throw new AutorizacaoLegadoException('Registro de autorizações ilegível.', 'AUTORIZACAO_AUSENTE');
            }
            $conteudo = $leitura['conteudo'];
            $registro = json_decode($conteudo, true, 8, JSON_THROW_ON_ERROR);
        } catch (AutorizacaoLegadoException $e) {
            throw $e;
        } catch (Throwable) {
            throw new AutorizacaoLegadoException('Registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
        }
        if (! is_array($registro) || ($registro['versao'] ?? null) !== '1.0.0' || ! is_string($registro['emissor_ref'] ?? null) || ! is_array($registro['autorizacoes'] ?? null) || ! is_string($registro['assinatura'] ?? null)) {
            throw new AutorizacaoLegadoException('Registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
        }
        $emissores = (array) config('legado.emissores_autorizados', []);
        if (! in_array($registro['emissor_ref'], $emissores, true)) {
            throw new AutorizacaoLegadoException('Emissor da prova de autorização não confiável.', 'AUTORIZACAO_EMISSOR_NAO_CONFIAVEL');
        }
        $chave = config('legado.chave_verificacao');
        if (! is_string($chave) || $chave === '') {
            throw new AutorizacaoLegadoException('Verificação de autorização indisponível.', 'AUTORIZACAO_INDISPONIVEL');
        }
        $semAssinatura = $registro;
        unset($semAssinatura['assinatura']);
        $esperada = hash_hmac('sha256', JsonCanonico::codificar($semAssinatura), $chave);
        if (! hash_equals($esperada, $registro['assinatura'])) {
            throw new AutorizacaoLegadoException('Prova de autorização adulterada.', 'AUTORIZACAO_ADULTERADA');
        }

        $finalidadeEsperada = (string) config('legado.finalidade', 'diagnostico_legado');
        $motivoEscopo = false;
        $motivoVigencia = null;
        foreach ($registro['autorizacoes'] as $autorizacao) {
            if (! is_array($autorizacao)) {
                throw new AutorizacaoLegadoException('Registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
            }
            $classeValida = is_string($autorizacao['classe_acesso'] ?? null) && in_array($autorizacao['classe_acesso'], (array) config('legado.classes', []), true);
            $idProva = $autorizacao['autorizacao_id'] ?? null;
            $idProvaValido = is_string($idProva) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $idProva) === 1 && preg_match('/[A-Za-z]/', $idProva) === 1 && Redator::texto($idProva) === $idProva;
            if (! $idProvaValido || ! is_string($autorizacao['operador_ref'] ?? null)
                || ! is_string($autorizacao['aprovador_ref'] ?? null) || ! is_string($autorizacao['finalidade'] ?? null)
                || ! is_string($autorizacao['fonte_id'] ?? null) || ! $classeValida
                || ! is_array($autorizacao['acoes'] ?? null) || ! is_string($autorizacao['valida_de'] ?? null)
                || ! is_string($autorizacao['valida_ate'] ?? null) || ! array_key_exists('revogada_em', $autorizacao)
            ) {
                throw new AutorizacaoLegadoException('Registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
            }
            $acoes = array_values(array_filter($autorizacao['acoes'], 'is_string'));
            if ($autorizacao['operador_ref'] !== $operadorRef || $autorizacao['finalidade'] !== $finalidadeEsperada) {
                continue;
            }
            if ($autorizacao['aprovador_ref'] === '' || $autorizacao['aprovador_ref'] === $autorizacao['operador_ref']) {
                continue;
            }
            if ($autorizacao['fonte_id'] !== $fonteId || $autorizacao['classe_acesso'] !== $classeAcesso || ! in_array($acao, $acoes, true)) {
                $motivoEscopo = true;

                continue;
            }
            try {
                $inicio = CarbonImmutable::parse($autorizacao['valida_de'])->utc();
                $fim = CarbonImmutable::parse($autorizacao['valida_ate'])->utc();
            } catch (Throwable) {
                throw new AutorizacaoLegadoException('Registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
            }
            if ($autorizacao['revogada_em'] !== null) {
                if (! is_string($autorizacao['revogada_em'])) {
                    throw new AutorizacaoLegadoException('Registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
                }
                $motivoVigencia = 'AUTORIZACAO_REVOGADA';

                continue;
            }
            if ($agora->lt($inicio) || $agora->gte($fim)) {
                $motivoVigencia = 'AUTORIZACAO_VENCIDA';

                continue;
            }
            if ($metadadosSha256 !== null) {
                $vinculo = $autorizacao['metadados_sha256'] ?? null;
                if (! is_string($vinculo) || preg_match('/^[0-9a-f]{64}$/', $vinculo) !== 1 || ! hash_equals($vinculo, $metadadosSha256)) {
                    $motivoVigencia = 'AUTORIZACAO_METADADOS_DIVERGENTES';

                    continue;
                }
            }
            if ($pacoteSha256 !== null) {
                $vinculoPacote = $autorizacao['pacote_sha256'] ?? null;
                if (! is_string($vinculoPacote) || preg_match('/^[0-9a-f]{64}$/', $vinculoPacote) !== 1 || ! hash_equals($vinculoPacote, $pacoteSha256)) {
                    $motivoVigencia = 'AUTORIZACAO_PACOTE_DIVERGENTE';

                    continue;
                }
            }
            if ($aceiteHash !== null) {
                $vinculoAceite = $autorizacao['aceite_hash'] ?? null;
                if (! is_string($vinculoAceite) || preg_match('/^[0-9a-f]{64}$/', $vinculoAceite) !== 1 || ! hash_equals($vinculoAceite, $aceiteHash)) {
                    $motivoVigencia = 'AUTORIZACAO_ACEITE_DIVERGENTE';

                    continue;
                }
            }

            return [
                'autorizacao_id' => $autorizacao['autorizacao_id'],
                'operador_ref' => $autorizacao['operador_ref'],
                'aprovador_ref' => $autorizacao['aprovador_ref'],
                'fonte_id' => $autorizacao['fonte_id'],
                'classe_acesso' => $autorizacao['classe_acesso'],
                'acao' => $acao,
                'prova_hash' => $leitura['sha256'],
            ];
        }
        if ($motivoVigencia !== null) {
            $mensagens = ['AUTORIZACAO_REVOGADA' => 'Autorização revogada.', 'AUTORIZACAO_VENCIDA' => 'Autorização vencida ou fora da vigência.', 'AUTORIZACAO_METADADOS_DIVERGENTES' => 'Prova de autorização não vincula o inventário de fontes atual.', 'AUTORIZACAO_PACOTE_DIVERGENTE' => 'Prova de autorização não vincula o manifesto do pacote atual.', 'AUTORIZACAO_ACEITE_DIVERGENTE' => 'Prova de aceite não vincula item, versão e justificativa aprovados.'];
            throw new AutorizacaoLegadoException($mensagens[$motivoVigencia], $motivoVigencia);
        }

        throw new AutorizacaoLegadoException(
            $motivoEscopo ? 'Autorização não cobre esta fonte, classe ou ação.' : 'Autorização institucional ausente.',
            $motivoEscopo ? 'AUTORIZACAO_ESCOPO' : 'AUTORIZACAO_AUSENTE',
        );
    }

    /**
     * @param  list<string>  $raizesProibidas
     */
    public function pode(
        string $operadorRef,
        string $acao,
        string $fonteId,
        string $classeAcesso,
        string $caminhoAutorizacoes,
        array $raizesProibidas = [],
    ): bool {
        try {
            $this->autorizar($operadorRef, $acao, $fonteId, $classeAcesso, $caminhoAutorizacoes, $raizesProibidas);

            return true;
        } catch (AutorizacaoLegadoException) {
            return false;
        }
    }

    /**
     * @param  list<string>  $raizesProibidas
     */
    private function validarRegistro(string $caminho, array $raizesProibidas): string
    {
        if ($caminho === '' || str_contains($caminho, "\0") || str_contains($caminho, '\\') || ! str_starts_with($caminho, '/')) {
            throw new AutorizacaoLegadoException('Caminho do registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
        }
        try {
            GuardaCaminhos::verificarCaminhoSemLinks($caminho);
        } catch (DiagnosticoLegadoException) {
            throw new AutorizacaoLegadoException('Registro de autorizações inseguro.', 'AUTORIZACAO_INVALIDA');
        }
        if (is_link($caminho)) {
            throw new AutorizacaoLegadoException('Registro de autorizações inseguro.', 'AUTORIZACAO_INVALIDA');
        }
        $real = realpath($caminho);
        if ($real === false || ! is_file($real) || ! is_readable($real)) {
            throw new AutorizacaoLegadoException('Registro de autorizações ausente.', 'AUTORIZACAO_AUSENTE');
        }
        foreach ($raizesProibidas as $raiz) {
            $prefixo = rtrim($raiz, '/').'/';
            if ($real === $raiz || str_starts_with($real, $prefixo)) {
                throw new AutorizacaoLegadoException('Registro de autorizações deve ser externo às raízes de dados.', 'AUTORIZACAO_INVALIDA');
            }
        }
        $perms = fileperms($real);
        if ($perms !== false && ($perms & 0222) !== 0) {
            throw new AutorizacaoLegadoException('Registro de autorizações precisa ser somente leitura, inclusive para o proprietário.', 'AUTORIZACAO_INVALIDA');
        }
        try {
            GuardaCaminhos::lerArquivoEstavel($real, 1024 * 1024);
        } catch (DiagnosticoLegadoException) {
            throw new AutorizacaoLegadoException('Registro de autorizações instável ou ilegível.', 'AUTORIZACAO_INVALIDA');
        }

        return $real;
    }
}
