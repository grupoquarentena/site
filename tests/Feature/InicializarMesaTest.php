<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\EstadoInstalacao;
use App\Funcionalidades\Identidade\EstadoInstalacaoException;
use App\Funcionalidades\Identidade\InicializacaoRecusadaException;
use App\Funcionalidades\Identidade\InicializarMesa;
use App\Funcionalidades\Identidade\ProvaInvalidaException;
use App\Funcionalidades\Identidade\Reautenticacao;
use App\Funcionalidades\Identidade\ReautenticacaoRecusadaException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Inicializacao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Support\ProvaSintetica;
use Tests\TestCase;

class InicializarMesaTest extends TestCase
{
    private const MOTIVO = 'Teste sintético da primeira designação';

    private string $dir;

    private Usuario $operador;

    private Pessoa $beneficiario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/estado-'.Str::random(8));
        ProvaSintetica::configurar($this->dir);
        ProvaSintetica::prepararEstado($this->dir);
        $this->operador = $this->criarUsuario('operador@example.invalid', 'Operador Exemplo');
        $this->beneficiario = $this->criarUsuario('beneficiaria@example.invalid', 'Beneficiaria Exemplo')->pessoa;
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

    private function criarUsuario(string $email, string $nome, bool $ativo = true): Usuario
    {
        $pessoa = Pessoa::query()->create(['nome_exibicao' => $nome, 'ativo' => $ativo]);

        return Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => 'senha-de-teste-exemplo',
            'ativo' => $ativo,
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function entrada(array $extra = []): array
    {
        $prova = ProvaSintetica::prova(array_merge([
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'encargo' => 'CG',
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => self::MOTIVO,
        ], $extra));

        return [
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'encargo' => 'CG',
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => self::MOTIVO,
            'prova' => $prova,
            'token' => app(Reautenticacao::class)->emitir($this->operador, 'senha-de-teste-exemplo'),
        ];
    }

    public function test_fluxo_autorizado_concede_designacao_trilha_e_marca(): void
    {
        $entrada = $this->entrada();
        $resultado = app(InicializarMesa::class)->executar($entrada);

        $this->assertGreaterThan(0, $resultado->designacaoId);
        $designacao = DesignacaoServico::query()->findOrFail($resultado->designacaoId);
        $this->assertSame('ativo', $designacao->status);
        $this->assertSame($this->beneficiario->id, $designacao->pessoa_id);

        // D2: 00:00 America/Bahia → 03:00 UTC; término inclusivo → 00:00 do dia seguinte em UTC-3.
        $this->assertSame('2026-12-01 03:00:00', $designacao->inicio->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-06-01 03:00:00', $designacao->termino->utc()->format('Y-m-d H:i:s'));

        $encargo = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $this->assertSame('Coordenador Geral', $encargo->nome);
        $this->assertSame(1, DesignacaoServico::query()->count());
        $this->assertSame(1, Inicializacao::query()->count());
        $this->assertDatabaseHas('inicializacoes', [
            'instalacao_id' => 'instalacao-teste',
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'designacao_id' => $designacao->id,
            'aprovador' => 'Aprovador Independente',
            'referencia' => 'REF-TESTE-001',
        ]);
        $auditoria = Auditoria::query()->where('acao', 'mesa.inicializada')->firstOrFail();
        $this->assertSame($resultado->correlacaoId, $auditoria->correlacao_id);
        $this->assertSame($resultado->auditoriaId, $auditoria->id);
        $this->assertTrue(EstadoInstalacao::atual()->estaInicializada());

        $meio = CarbonImmutable::parse('2027-01-15 12:00', 'America/Bahia');
        $this->assertTrue(app(Capacidades::class)->temEncargoVigente($this->beneficiario->id, 'CG', $meio));
        $this->assertFalse(app(Capacidades::class)->temEncargoVigente($this->beneficiario->id, 'SGT', $meio));
    }

    public function test_cli_autorizado_por_prompt_oculto_exigindo_confirmacao(): void
    {
        $prova = $this->entrada()['prova'];
        $arquivo = $this->dir.'/prova.json';
        file_put_contents($arquivo, $prova);

        $this->artisan('mesa:inicializar', [
            '--operador' => (string) $this->operador->id,
            '--beneficiario' => (string) $this->beneficiario->id,
            '--encargo' => 'CG',
            '--inicio' => '2026-12-01',
            '--termino' => '2027-05-31',
            '--motivo' => self::MOTIVO,
            '--prova' => $arquivo,
        ])
            ->expectsConfirmation('Confirma exatamente a operação autorizada pela prova?', 'yes')
            ->expectsQuestion('Senha do operador (reautenticação)', 'senha-de-teste-exemplo')
            ->expectsOutputToContain('Mesa inicializada.')
            ->assertExitCode(0);

        $this->assertSame(1, DesignacaoServico::query()->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'mesa.reautenticacao.aceita']);
    }

    public function test_reauth_com_senha_errada_nao_concede(): void
    {
        $arquivo = $this->dir.'/prova.json';
        file_put_contents($arquivo, $this->entrada()['prova']);

        $this->artisan('mesa:inicializar', [
            '--operador' => (string) $this->operador->id,
            '--beneficiario' => (string) $this->beneficiario->id,
            '--encargo' => 'CG',
            '--inicio' => '2026-12-01',
            '--termino' => '2027-05-31',
            '--motivo' => self::MOTIVO,
            '--prova' => $arquivo,
        ])
            ->expectsConfirmation('Confirma exatamente a operação autorizada pela prova?', 'yes')
            ->expectsQuestion('Senha do operador (reautenticação)', 'senha-errada')
            ->assertExitCode(1);

        $this->assertSame(0, DesignacaoServico::query()->count());
        $this->assertSame(0, Inicializacao::query()->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'mesa.reautenticacao.recusada']);
        $this->assertFalse(EstadoInstalacao::atual()->estaInicializada());
    }

    public function test_confirmacao_negada_nao_concede(): void
    {
        $arquivo = $this->dir.'/prova.json';
        file_put_contents($arquivo, $this->entrada()['prova']);

        $this->artisan('mesa:inicializar', [
            '--operador' => (string) $this->operador->id,
            '--beneficiario' => (string) $this->beneficiario->id,
            '--encargo' => 'CG',
            '--inicio' => '2026-12-01',
            '--termino' => '2027-05-31',
            '--motivo' => self::MOTIVO,
            '--prova' => $arquivo,
        ])
            ->expectsConfirmation('Confirma exatamente a operação autorizada pela prova?', 'no')
            ->assertExitCode(1);

        $this->assertSame(0, DesignacaoServico::query()->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'mesa.reautenticacao.recusada', 'justificativa' => 'Confirmação da operação negada.']);
    }

    public function test_prova_adulterada_e_recusada(): void
    {
        $entrada = $this->entrada();
        $dados = json_decode($entrada['prova'], true);
        $dados['motivo'] = 'Outro motivo';
        $entrada['prova'] = json_encode($dados);

        $this->expectException(ProvaInvalidaException::class);
        try {
            app(InicializarMesa::class)->executar($entrada);
        } finally {
            $this->assertSame(0, DesignacaoServico::query()->count());
            $this->assertDatabaseHas('auditorias', ['acao' => 'mesa.inicializacao.recusada']);
        }
    }

    public function test_prova_vencida_e_recusada(): void
    {
        $entrada = $this->entrada([
            'valido_de' => now()->subDays(2)->utc()->toIso8601String(),
            'valido_ate' => now()->subDay()->utc()->toIso8601String(),
        ]);

        $this->expectException(ProvaInvalidaException::class);
        app(InicializarMesa::class)->executar($entrada);
    }

    public function test_autoconcessao_exige_aprovador_independente(): void
    {
        $entrada = $this->entrada(['beneficiario_id' => $this->operador->pessoa_id, 'aprovador' => 'Operador Exemplo', 'motivo' => self::MOTIVO]);
        $entrada['beneficiario_id'] = $this->operador->pessoa_id;

        $this->expectException(ProvaInvalidaException::class);
        try {
            app(InicializarMesa::class)->executar($entrada);
        } finally {
            $this->assertSame(0, DesignacaoServico::query()->count());
        }
    }

    public function test_autoconcessao_autorizada_por_aprovador_distinto_concede(): void
    {
        $entrada = $this->entrada([
            'beneficiario_id' => $this->operador->pessoa_id,
            'aprovador' => 'Aprovador Independente',
            'motivo' => self::MOTIVO,
        ]);
        $entrada['beneficiario_id'] = $this->operador->pessoa_id;

        $resultado = app(InicializarMesa::class)->executar($entrada);

        $this->assertGreaterThan(0, $resultado->designacaoId);
        $this->assertSame(1, DesignacaoServico::query()->count());
    }

    public function test_encargo_fora_de_cg_sg_e_periodo_invalido_sao_recusados(): void
    {
        $entrada = $this->entrada(['encargo' => 'TR']);
        try {
            app(InicializarMesa::class)->executar($entrada);
            $this->fail('Encargo fora de CG/SG deveria ser recusado.');
        } catch (ProvaInvalidaException) {
            $this->assertSame(0, DesignacaoServico::query()->count());
        }

        $entrada = $this->entrada(['inicio' => '2027-05-31', 'termino' => '2026-12-01']);
        try {
            app(InicializarMesa::class)->executar($entrada);
            $this->fail('Período invertido deveria ser recusado.');
        } catch (ProvaInvalidaException) {
            $this->assertSame(0, DesignacaoServico::query()->count());
        }
    }

    public function test_consumo_unico_recusa_repeticao_e_encerramento_nao_rearma(): void
    {
        $entrada = $this->entrada();
        app(InicializarMesa::class)->executar($entrada);

        try {
            app(InicializarMesa::class)->executar($this->entrada());
            $this->fail('Repetição deveria ser recusada.');
        } catch (InicializacaoRecusadaException) {
            $this->assertSame(1, DesignacaoServico::query()->count());
        }

        DesignacaoServico::query()->update(['status' => 'destituido']);
        try {
            app(InicializarMesa::class)->executar($this->entrada());
            $this->fail('Encerramento não pode rearmar o bootstrap.');
        } catch (InicializacaoRecusadaException) {
            $this->assertSame(1, Inicializacao::query()->count());
        }
    }

    public function test_instalacao_ausente_falha_fechada(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }

        $this->expectException(EstadoInstalacaoException::class);
        app(InicializarMesa::class)->executar($this->entrada());
    }

    public function test_estado_ja_inicializado_sem_registro_no_banco_recusa(): void
    {
        // Restore anterior ao consumo: banco sem inicialização, evidência externa já consumida.
        foreach (glob($this->dir.'/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }
        ProvaSintetica::prepararEstado($this->dir, ['inicializada' => true]);

        $this->expectException(InicializacaoRecusadaException::class);
        try {
            app(InicializarMesa::class)->executar($this->entrada());
        } finally {
            $this->assertSame(0, DesignacaoServico::query()->count());
        }
    }

    public function test_reserva_pendente_bloqueia_como_estado_incerto(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }
        ProvaSintetica::prepararEstado($this->dir, ['inicializada' => false, 'reserva' => ['token' => 'pendente']]);

        $this->expectException(EstadoInstalacaoException::class);
        app(InicializarMesa::class)->executar($this->entrada());
    }

    public function test_usuario_criar_fechado_apos_consumo(): void
    {
        app(InicializarMesa::class)->executar($this->entrada());

        $this->artisan('usuario:criar', ['email' => 'novo@example.invalid', '--nome' => 'Pessoa Nova'])
            ->expectsQuestion('Senha de acesso (mínimo 12 caracteres)', 'uma-senha-exemplo')
            ->assertExitCode(1);

        $pessoaSemConta = Pessoa::query()->create(['nome_exibicao' => 'Pessoa Sem Conta', 'ativo' => true]);
        $this->artisan('usuario:criar', [
            'email' => 'novo2@example.invalid',
            '--pessoa' => (string) $pessoaSemConta->id,
        ])
            ->expectsQuestion('Senha de acesso (mínimo 12 caracteres)', 'uma-senha-exemplo')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('usuarios', ['email' => 'novo@example.invalid']);
    }

    public function test_rollback_por_falha_na_trilha_nao_concede_nem_consome(): void
    {
        $encargosAntes = Encargo::query()->count();
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'mesa.inicializada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });

        try {
            app(InicializarMesa::class)->executar($this->entrada());
            $this->fail('Falha na trilha deveria reverter a transação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, DesignacaoServico::query()->count());
        $this->assertSame(0, Inicializacao::query()->count());
        $this->assertSame($encargosAntes, Encargo::query()->count());
        $estado = EstadoInstalacao::atual()->ler();
        $this->assertFalse($estado['inicializada']);
        $this->assertArrayNotHasKey('reserva', $estado);
    }

    public function test_operador_inativo_e_recusado_pela_policy(): void
    {
        $this->operador->update(['ativo' => false]);
        $arquivo = $this->dir.'/prova.json';
        file_put_contents($arquivo, ProvaSintetica::prova([
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'encargo' => 'CG',
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => self::MOTIVO,
        ]));

        $this->artisan('mesa:inicializar', [
            '--operador' => (string) $this->operador->id,
            '--beneficiario' => (string) $this->beneficiario->id,
            '--encargo' => 'CG',
            '--inicio' => '2026-12-01',
            '--termino' => '2027-05-31',
            '--motivo' => self::MOTIVO,
            '--prova' => $arquivo,
        ])->assertExitCode(1);

        $this->assertSame(0, DesignacaoServico::query()->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'mesa.reautenticacao.recusada']);
    }

    public function test_datas_invalidas_sao_recusadas(): void
    {
        $prova = ProvaSintetica::prova([
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'encargo' => 'CG',
            'inicio' => '2027-02-30',
            'termino' => '2027-05-31',
            'motivo' => self::MOTIVO,
        ]);

        $this->expectException(ProvaInvalidaException::class);
        app(InicializarMesa::class)->executar([
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'encargo' => 'CG',
            'inicio' => '2027-02-30',
            'termino' => '2027-05-31',
            'motivo' => self::MOTIVO,
            'prova' => $prova,
            'token' => app(Reautenticacao::class)->emitir($this->operador, 'senha-de-teste-exemplo'),
        ]);
    }

    public function test_servico_exige_token_de_reautenticacao(): void
    {
        $entrada = $this->entrada();
        $entrada['token'] = 'token-invalido';

        $this->expectException(ReautenticacaoRecusadaException::class);
        try {
            app(InicializarMesa::class)->executar($entrada);
        } finally {
            $this->assertSame(0, DesignacaoServico::query()->count());
        }
    }
}
