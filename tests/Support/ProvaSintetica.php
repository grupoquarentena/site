<?php

namespace Tests\Support;

use App\Funcionalidades\Identidade\EstadoInstalacao;
use App\Funcionalidades\Identidade\VerificarProva;
use Illuminate\Support\Str;

final class ProvaSintetica
{
    private static ?string $keypair = null;

    public static function configurar(string $dir): void
    {
        if (self::$keypair === null) {
            self::$keypair = sodium_crypto_sign_keypair();
        }

        config([
            'identidade.instalacao_id' => 'instalacao-teste',
            'identidade.estado_dir' => $dir,
            'identidade.ancora_publica' => base64_encode(sodium_crypto_sign_publickey(self::$keypair)),
            'identidade.ancora_id' => 'ancora-teste',
        ]);
    }

    public static function prepararEstado(string $dir, ?array $extra = []): string
    {
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $caminho = $dir.'/'.hash('sha256', (string) config('identidade.instalacao_id')).'.json';
        $dados = array_merge([
            'instalacao_id' => config('identidade.instalacao_id'),
            'inicializada' => false,
        ], $extra);
        $dados['hmac'] = EstadoInstalacao::atual()->assinatura($dados);
        file_put_contents($caminho, json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $caminho;
    }

    /** @param array<string, mixed> $campos */
    public static function prova(array $campos = []): string
    {
        $payload = array_merge([
            'prova_id' => (string) Str::uuid(),
            'instalacao_id' => config('identidade.instalacao_id'),
            'operador_id' => 1,
            'beneficiario_id' => 2,
            'encargo' => 'CG',
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => 'Teste sintético da primeira designação',
            'aprovador' => 'Aprovador Independente',
            'referencia' => 'REF-TESTE-001',
            'emissor' => config('identidade.ancora_id'),
            'valido_de' => now()->subHour()->utc()->toIso8601String(),
            'valido_ate' => now()->addHour()->utc()->toIso8601String(),
        ], $campos);

        $canonico = VerificarProva::canonicalizar($payload);
        $payload['assinatura'] = base64_encode(sodium_crypto_sign_detached($canonico, sodium_crypto_sign_secretkey(self::$keypair)));

        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
