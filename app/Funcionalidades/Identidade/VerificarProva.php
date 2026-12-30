<?php

namespace App\Funcionalidades\Identidade;

use App\Funcionalidades\Servico\Vigencia;
use Carbon\CarbonImmutable;

class VerificarProva
{
    /** @var list<string> */
    private const CAMPOS = [
        'prova_id', 'instalacao_id', 'operador_id', 'beneficiario_id', 'encargo',
        'inicio', 'termino', 'motivo', 'aprovador', 'referencia', 'emissor',
        'valido_de', 'valido_ate', 'assinatura',
    ];

    public function verificar(string $conteudo): ProvaVerificada
    {
        $dados = json_decode($conteudo, true);
        if (! is_array($dados)) {
            throw new ProvaInvalidaException('Prova não é um JSON válido.');
        }

        foreach (self::CAMPOS as $campo) {
            if (! array_key_exists($campo, $dados)) {
                throw new ProvaInvalidaException("Prova sem o campo obrigatório {$campo}.");
            }
        }

        foreach (['prova_id', 'instalacao_id', 'encargo', 'inicio', 'termino', 'motivo', 'aprovador', 'referencia', 'emissor', 'valido_de', 'valido_ate', 'assinatura'] as $campo) {
            if (! is_string($dados[$campo]) || trim($dados[$campo]) === '') {
                throw new ProvaInvalidaException("Prova com o campo {$campo} inválido.");
            }
        }
        foreach (['operador_id', 'beneficiario_id'] as $campo) {
            if (! is_int($dados[$campo]) || $dados[$campo] < 1) {
                throw new ProvaInvalidaException("Prova com o campo {$campo} inválido.");
            }
        }

        if (! in_array($dados['encargo'], ['CG', 'SG'], true)) {
            throw new ProvaInvalidaException('Encargo da prova fora de CG/SG.');
        }
        if (! Vigencia::dataCivilValida($dados['inicio']) || ! Vigencia::dataCivilValida($dados['termino']) || $dados['inicio'] > $dados['termino']) {
            throw new ProvaInvalidaException('Período da prova inválido.');
        }

        $ancora = config('identidade.ancora_publica');
        if (! is_string($ancora) || $ancora === '') {
            throw new ProvaInvalidaException('Âncora pública ausente.');
        }
        $chavePublica = base64_decode($ancora, true);
        if ($chavePublica === false || strlen($chavePublica) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new ProvaInvalidaException('Âncora pública inválida.');
        }

        $assinatura = base64_decode($dados['assinatura'], true);
        if ($assinatura === false || strlen($assinatura) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new ProvaInvalidaException('Assinatura inválida.');
        }

        $canonico = self::canonicalizar($dados);
        if (! sodium_crypto_sign_verify_detached($assinatura, $canonico, $chavePublica)) {
            throw new ProvaInvalidaException('Assinatura não confere.');
        }

        if ($dados['emissor'] !== (string) config('identidade.ancora_id')) {
            throw new ProvaInvalidaException('Emissor não confiável.');
        }
        $instalacao = config('identidade.instalacao_id');
        if (! is_string($instalacao) || $instalacao === '' || $dados['instalacao_id'] !== $instalacao) {
            throw new ProvaInvalidaException('Prova destinada a outra instalação.');
        }

        $formato = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/';
        if (! preg_match($formato, $dados['valido_de']) || ! preg_match($formato, $dados['valido_ate'])) {
            throw new ProvaInvalidaException('Janela de validade inválida.');
        }
        try {
            $validoDe = CarbonImmutable::instance(new \DateTimeImmutable($dados['valido_de']))->utc();
            $validoAte = CarbonImmutable::instance(new \DateTimeImmutable($dados['valido_ate']))->utc();
        } catch (\Throwable) {
            throw new ProvaInvalidaException('Janela de validade inválida.');
        }
        $agora = CarbonImmutable::now()->utc();
        if ($agora->lessThan($validoDe) || $agora->greaterThan($validoAte)) {
            throw new ProvaInvalidaException('Prova fora da janela de validade.');
        }

        return new ProvaVerificada(
            provaId: $dados['prova_id'],
            instalacaoId: $dados['instalacao_id'],
            operadorId: $dados['operador_id'],
            beneficiarioId: $dados['beneficiario_id'],
            encargo: $dados['encargo'],
            inicio: $dados['inicio'],
            termino: $dados['termino'],
            motivo: $dados['motivo'],
            aprovador: $dados['aprovador'],
            referencia: $dados['referencia'],
            emissor: $dados['emissor'],
            digest: hash('sha256', $canonico),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function canonicalizar(array $payload): string
    {
        unset($payload['assinatura']);
        self::ordenar($payload);

        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<mixed>  $valor
     */
    private static function ordenar(array &$valor): void
    {
        ksort($valor);
        foreach ($valor as &$item) {
            if (is_array($item)) {
                self::ordenar($item);
            }
        }
        unset($item);
    }
}
