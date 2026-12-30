<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\EstadoInstalacao;
use App\Funcionalidades\Identidade\EstadoInstalacaoException;
use App\Funcionalidades\Identidade\InicializacaoRecusadaException;
use Illuminate\Support\Str;
use Tests\Support\ProvaSintetica;
use Tests\TestCase;

class EstadoInstalacaoTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/estado-'.Str::random(8));
        ProvaSintetica::configurar($this->dir);
        ProvaSintetica::prepararEstado($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function test_arquivo_ausente_falha_fechado(): void
    {
        unlink(EstadoInstalacao::atual()->caminho());

        $this->expectException(EstadoInstalacaoException::class);
        EstadoInstalacao::atual()->exigirNaoInicializada();
    }

    public function test_arquivo_com_outra_instalacao_e_recusado(): void
    {
        file_put_contents(EstadoInstalacao::atual()->caminho(), json_encode(['instalacao_id' => 'outra', 'inicializada' => false]));

        $this->expectException(EstadoInstalacaoException::class);
        EstadoInstalacao::atual()->exigirNaoInicializada();
    }

    public function test_reserva_confirmacao_e_liberacao(): void
    {
        $estado = EstadoInstalacao::atual();
        $token = $estado->reservar('prova-1', 'corr-1');

        try {
            $estado->exigirNaoInicializada();
            $this->fail('Reserva pendente deveria bloquear.');
        } catch (EstadoInstalacaoException) {
            $this->assertSame('prova-1', $estado->ler()['reserva']['prova_id']);
        }

        $estado->liberarReserva($token);
        $estado->exigirNaoInicializada();

        $token = $estado->reservar('prova-1', 'corr-1');
        $estado->confirmar($token, ['prova_id' => 'prova-1']);
        $this->assertTrue($estado->estaInicializada());

        $this->expectException(InicializacaoRecusadaException::class);
        $estado->exigirNaoInicializada();
    }

    public function test_confirmacao_com_token_errado_e_recusada(): void
    {
        $estado = EstadoInstalacao::atual();
        $estado->reservar('prova-1', 'corr-1');

        $this->expectException(EstadoInstalacaoException::class);
        $estado->confirmar('token-incorreto', []);
    }

    public function test_apos_consumo_nao_permite_nova_reserva(): void
    {
        $estado = EstadoInstalacao::atual();
        $token = $estado->reservar('prova-1', 'corr-1');
        $estado->confirmar($token, []);

        $this->expectException(InicializacaoRecusadaException::class);
        $estado->reservar('prova-2', 'corr-2');
    }

    public function test_arquivo_adulterado_sem_hmac_e_recusado(): void
    {
        $caminho = EstadoInstalacao::atual()->caminho();
        $dados = json_decode((string) file_get_contents($caminho), true);
        $dados['inicializada'] = true;
        file_put_contents($caminho, json_encode($dados));

        $this->expectException(EstadoInstalacaoException::class);
        EstadoInstalacao::atual()->exigirNaoInicializada();
    }
}
