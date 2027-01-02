<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\CustodiaIndisponivelException;
use App\Funcionalidades\Identidade\EstadoInstalacaoException;
use App\Funcionalidades\Identidade\PrepararCustodia;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Identidade\VerificarFatores;
use App\Models\Auditoria;
use App\Models\Custodia;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\ProvaSintetica;
use Tests\TestCase;

class PrepararCustodiaTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/custodia-'.Str::random(6));
        ProvaSintetica::configurar($this->dir);
        ProvaSintetica::prepararEstado($this->dir);
    }

    private function pessoa(string $nome): Pessoa
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = $nome;
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();

        return $pessoa;
    }

    private function conta(Pessoa $pessoa, string $email): Usuario
    {
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    private function habilitarD7(Usuario $elegivel, array $extra = []): void
    {
        config(array_merge([
            'identidade.custodia_habilitada' => true,
            'identidade.custodia_politica_versao' => 'D7-v1',
            'identidade.custodia_elegiveis' => [$elegivel->email],
            'identidade.custodia_metodos_mfa' => ['totp_sintetico'],
            'identidade.custodia_prova_recuperacao_hash' => app(VerificarFatores::class)->hash('PROVA-INDEPENDENTE-1'),
            'identidade.custodia_ensaio_recuperacao_ok' => true,
            'identidade.custodia_ttl_horas' => 12,
            'identidade.custodia_inatividade_dias' => 30,
        ], $extra));
    }

    public function test_prontidao_default_desabilitada_e_apos_d7_com_custodia(): void
    {
        $servico = app(PrepararCustodia::class);
        $prontidao = $servico->prontidao();
        $this->assertFalse($prontidao['habilitada']);
        $this->assertStringContainsString('D7 pendente', implode(' ', $prontidao['pendencias']));
        $this->assertStringContainsString('TTL', implode(' ', $prontidao['pendencias']));

        $this->artisan('contingencia:preparar', ['--acao' => 'prontidao'])
            ->expectsOutputToContain('Contingência habilitada: não')
            ->assertExitCode(0);

        $usuario = $this->conta($this->pessoa('Custodiante'), 'custodiante@example.invalid');
        $this->habilitarD7($usuario);
        $servico->preparar($usuario, 'cofre-ref-001', 'totp_sintetico', 'FATOR-1', 'Provisionamento inicial', true);

        $prontidao = $servico->prontidao();
        $this->assertTrue($prontidao['habilitada']);
        $this->assertSame([], $prontidao['pendencias']);
    }

    public function test_cli_preparar_autorizado_sem_vazar_segredo(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante CLI'), 'custodia-cli@example.invalid');
        $this->habilitarD7($usuario);

        $this->artisan('contingencia:preparar', [
            '--usuario' => $usuario->email,
            '--acao' => 'preparar',
            '--cofre' => 'cofre-ref-001',
            '--motivo' => 'Provisionamento D7 inicial',
        ])->expectsQuestion('Senha pessoal para reautenticação', 'uma-senha-segura')
            ->expectsQuestion('Confirma a operação de custódia (D7)?', 'yes')
            ->expectsQuestion('Fator do método homologado (oculto)', 'FATOR-SECRETO-ABC')
            ->expectsOutputToContain('Custódia preparada')
            ->assertExitCode(0);

        $custodia = Custodia::query()->firstOrFail();
        $this->assertSame('instalacao-teste', $custodia->instalacao_id);
        $this->assertSame($usuario->id, $custodia->usuario_id);
        $this->assertSame(1, $custodia->versao);
        $this->assertSame('ativa', $custodia->estado);
        $this->assertSame('D7-v1', $custodia->politica_versao);
        $this->assertSame(64, strlen((string) $custodia->verificador));
        $this->assertNotSame('FATOR-SECRETO-ABC', $custodia->verificador);

        $audit = Auditoria::query()->where('acao', 'custodia.preparada')->firstOrFail();
        $this->assertSame($usuario->id, $audit->usuario_id);
        $this->assertSame('cli', $audit->origem);
        $codificado = json_encode($audit->depois_redigido);
        $this->assertStringNotContainsString('FATOR-SECRETO-ABC', $codificado);
        $this->assertStringNotContainsString((string) $custodia->verificador, $codificado);
    }

    public function test_negativas_d7_elegibilidade_reautenticacao_e_duplicidade(): void
    {
        $servico = app(PrepararCustodia::class);
        $usuario = $this->conta($this->pessoa('Custodiante Neg'), 'custodia-neg@example.invalid');

        try {
            $servico->preparar($usuario, 'cofre', 'totp_sintetico', 'F1', 'Motivo', true);
            $this->fail('D7 desligado deveria negar.');
        } catch (CustodiaIndisponivelException) {
            $this->addToAssertionCount(1);
        }

        $this->habilitarD7($usuario, ['identidade.custodia_elegiveis' => ['outro@example.invalid']]);
        $this->artisan('contingencia:preparar', ['--usuario' => $usuario->email, '--acao' => 'preparar', '--cofre' => 'x', '--motivo' => 'y'])
            ->expectsOutputToContain('sem autoridade de custódia')
            ->assertExitCode(1);
        $this->assertDatabaseHas('auditorias', ['acao' => 'custodia.acesso.negado', 'usuario_id' => $usuario->id]);

        $this->habilitarD7($usuario);
        try {
            $servico->preparar($usuario, 'cofre', 'totp_sintetico', 'F1', 'Motivo', false);
            $this->fail('Sem reautenticação deveria negar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        // Senha errada no CLI: nega e não grava custódia.
        $this->artisan('contingencia:preparar', ['--usuario' => $usuario->email, '--acao' => 'preparar', '--cofre' => 'x', '--motivo' => 'y'])
            ->expectsQuestion('Senha pessoal para reautenticação', 'senha-errada')
            ->expectsOutputToContain('Reautenticação pessoal falhou')
            ->assertExitCode(1);
        $this->assertSame(0, Custodia::query()->count());

        // Fator vazio/ausente e método não homologado.
        try {
            $servico->preparar($usuario, 'cofre', 'totp_sintetico', '   ', 'Motivo', true);
            $this->fail('Fator vazio deveria negar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $servico->preparar($usuario, 'cofre', 'sms_qualquer', 'F1', 'Motivo', true);
            $this->fail('Método não homologado deveria negar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $servico->preparar($usuario, 'cofre', 'totp_sintetico', 'F1', 'Motivo', true);
        try {
            $servico->preparar($usuario, 'cofre', 'totp_sintetico', 'F1', 'Motivo', true);
            $this->fail('Custódia ativa duplicada deveria negar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, Custodia::query()->count());
    }

    public function test_rotacao_rejeita_material_anterior_e_versiona(): void
    {
        $servico = app(PrepararCustodia::class);
        $usuario = $this->conta($this->pessoa('Custodiante Rot'), 'custodia-rot@example.invalid');
        $outro = $this->conta($this->pessoa('Outro Elegivel'), 'outro-elegivel@example.invalid');
        $this->habilitarD7($usuario, ['identidade.custodia_elegiveis' => [$usuario->email, $outro->email]]);

        $custodia = $servico->preparar($usuario, 'cofre', 'totp_sintetico', 'FATOR-1', 'Inicial', true);
        $this->assertTrue($servico->verificarFator($custodia, 'FATOR-1'));
        $this->assertFalse($servico->verificarFator($custodia, 'FATOR-2'));
        $this->assertFalse($servico->verificarFator($custodia, ''));

        $rotacionada = $servico->rotacionar($custodia->id, $usuario, 'FATOR-2', 'Rotação periódica', true);
        $this->assertSame($custodia->id, $rotacionada->id);
        $this->assertSame(2, $rotacionada->versao);
        $this->assertSame(2, $rotacionada->revisao);
        $this->assertFalse($servico->verificarFator($rotacionada, 'FATOR-1'));
        $this->assertTrue($servico->verificarFator($rotacionada, 'FATOR-2'));

        try {
            $servico->rotacionar($custodia->id, $usuario, 'FATOR-2', 'Reutilização', true);
            $this->fail('Fator reutilizado deveria ser rejeitado.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $audit = Auditoria::query()->where('acao', 'custodia.rotacionada')->firstOrFail();
        $this->assertStringNotContainsString('FATOR-2', json_encode($audit->depois_redigido));
        $this->assertSame(1, $audit->antes_redigido['versao'] ?? null);
        $this->assertSame(2, $audit->depois_redigido['versao'] ?? null);

        try {
            $servico->rotacionar($custodia->id, $outro, 'FATOR-X', 'Tentativa', true);
            $this->fail('Rotação por outro operador deveria negar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_recuperacao_segura_revoga_material_comprometido(): void
    {
        $servico = app(PrepararCustodia::class);
        $usuario = $this->conta($this->pessoa('Custodiante Rec'), 'custodia-rec@example.invalid');
        $this->habilitarD7($usuario);
        $custodia = $servico->preparar($usuario, 'cofre', 'totp_sintetico', 'FATOR-1', 'Inicial', true);

        try {
            $servico->recuperar($custodia->id, $usuario, 'prova-errada', 'FATOR-NOVO', 'Perda do fator', true);
            $this->fail('Prova inválida deveria negar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('ativa', $custodia->fresh()->estado);

        $nova = $servico->recuperar($custodia->id, $usuario, 'PROVA-INDEPENDENTE-1', 'FATOR-NOVO', 'Perda do fator', true);
        $this->assertNotSame($custodia->id, $nova->id);
        $this->assertSame(2, $nova->versao);
        $this->assertSame('ativa', $nova->estado);
        $this->assertSame('revogada', $custodia->fresh()->estado);
        $this->assertNotNull($custodia->fresh()->revogada_em);
        $this->assertTrue($servico->verificarFator($nova, 'FATOR-NOVO'));
        $this->assertFalse($servico->verificarFator($custodia->fresh(), 'FATOR-1'));

        $audit = Auditoria::query()->where('acao', 'custodia.recuperada')->firstOrFail();
        $this->assertStringNotContainsString('FATOR-NOVO', json_encode($audit->depois_redigido));
        $this->assertSame($custodia->id, $audit->depois_redigido['substitui_custodia_id'] ?? null);

        try {
            $servico->rotacionar($custodia->id, $usuario, 'FATOR-3', 'Rotação de revogada', true);
            $this->fail('Rotação não restaura custódia revogada.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_falha_de_trilha_reverte_preparo_e_rotacao(): void
    {
        $servico = app(PrepararCustodia::class);
        $usuario = $this->conta($this->pessoa('Custodiante Rollback'), 'custodia-rb@example.invalid');
        $this->habilitarD7($usuario);
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'custodia.preparada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(PrepararCustodia::class)->preparar($usuario, 'cofre', 'totp_sintetico', 'F1', 'Motivo', true);
            $this->fail('Falha de trilha deveria reverter o preparo.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, Custodia::query()->count());

        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $custodia = app(PrepararCustodia::class)->preparar($usuario, 'cofre', 'totp_sintetico', 'F1', 'Motivo', true);

        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'custodia.rotacionada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(PrepararCustodia::class)->rotacionar($custodia->id, $usuario, 'F2', 'Rotação', true);
            $this->fail('Falha de trilha deveria reverter a rotação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $custodia->refresh();
        $this->assertSame(1, $custodia->versao);
        $this->assertTrue($servico->verificarFator($custodia, 'F1'));
        $this->assertFalse($servico->verificarFator($custodia, 'F2'));

        // Rollback da recuperação quando a trilha falha: custódia ativa permanece íntegra (sem duplicar nova).
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'custodia.recuperada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(PrepararCustodia::class)->recuperar($custodia->id, $usuario, 'PROVA-INDEPENDENTE-1', 'F3', 'Recuperação', true);
            $this->fail('Falha de trilha deveria reverter a recuperação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $custodia->refresh();
        $this->assertSame('ativa', $custodia->estado);
        $this->assertSame(1, $custodia->versao);
        $this->assertSame(1, Custodia::query()->count());
        $this->assertTrue(app(PrepararCustodia::class)->verificarFator($custodia, 'F1'));
    }

    public function test_instalacao_sem_evidencia_valida_nega_e_nao_ha_rotas_novas(): void
    {
        $servico = app(PrepararCustodia::class);
        $usuario = $this->conta($this->pessoa('Custodiante Sem Evidência'), 'custodia-sem@example.invalid');
        $this->habilitarD7($usuario);
        config(['identidade.estado_dir' => $this->dir.'-ausente']);

        try {
            $servico->preparar($usuario, 'cofre', 'totp_sintetico', 'F1', 'Motivo', true);
            $this->fail('Evidência ausente deveria negar.');
        } catch (EstadoInstalacaoException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, Custodia::query()->count());
        $rotas = collect(Route::getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'custodia'))->count();
        $this->assertSame(0, $rotas);
    }
}
