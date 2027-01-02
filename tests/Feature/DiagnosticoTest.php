<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ConsultarExecucoes;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\ExecucaoRotina;
use App\Models\Integracao;
use App\Models\MensagemSaida;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class DiagnosticoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->app->instance(ResolverEnderecos::class, new class extends ResolverEnderecos
        {
            /** @return list<string> */
            public function resolver(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    private function pessoa(string $nome): Pessoa
    {
        $p = new Pessoa;
        $p->nome_exibicao = $nome;
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();

        return $p;
    }

    private function conta(Pessoa $p): Usuario
    {
        $u = Usuario::query()->create(['pessoa_id' => $p->id, 'email' => 'u-'.Str::random(6).'@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $u;
    }

    private function gestor(): Usuario
    {
        $p = $this->pessoa('Gestor Diagnóstico');
        $u = $this->conta($p);
        $e = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create(['pessoa_id' => $p->id, 'encargo_id' => $e->id, 'inicio' => now()->subDay(), 'termino' => now()->addDays(90), 'status' => 'ativo']);

        return $u;
    }

    private function mensagem(string $status, ?string $chave = null): MensagemSaida
    {
        return MensagemSaida::query()->create([
            'modelo_chave' => 'teste_institucional_v1', 'modelo_versao' => 1, 'dono_modulo' => 'comunicacao',
            'origem' => 'web', 'correlacao' => (string) Str::uuid(), 'status' => $status,
            'chave_idempotencia' => $chave ?? 'diag:'.Str::uuid(), 'tentativas' => 0,
            'atualizado_em' => now()->utc(), 'erro_redigido' => $status === 'falha' ? 'Falha sanitizada do provedor.' : null,
            'destinatario_cipher' => null, 'contexto_cifrado' => ['segredo_interno' => 'NAO_EXPOR'],
        ]);
    }

    public function test_policy_leitura_auditada_heartbeat_ausente_filtro_invalido_e_opcionais(): void
    {
        $this->get('/admin/diagnosticos')->assertRedirect(route('entrar.form'));
        $comum = $this->conta($this->pessoa('Comum'));
        $this->actingAs($comum)->get('/admin/diagnosticos')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'diagnostico.acesso.negado', 'usuario_id' => $comum->id]);

        $gestor = $this->gestor();
        $rotina = RotinaProgramada::query()->create(['chave' => 'lembretes_mandato', 'nome' => 'Lembretes', 'ativo' => true, 'agenda' => [], 'dono_modulo' => 'comunicacao', 'versao' => 1]);
        ExecucaoRotina::query()->create(['rotina_id' => $rotina->id, 'rotina_chave' => 'lembretes_mandato', 'iniciada_em' => now()->utc()->subMinutes(20), 'status' => 'em_execucao', 'correlacao' => (string) Str::uuid(), 'heartbeat_em' => now()->utc()->subMinutes(10)]);
        Integracao::query()->create(['chave' => 'evolution', 'nome' => 'Evolution', 'endpoint' => 'https://integracoes.example.com/api', 'versao_api' => 'v2', 'ativo' => true, 'editavel_por' => 'CG,SG', 'escopo' => 'comunicacao', 'revisao' => 2, 'parametros' => ['segredo' => 'nao-expor']]);
        $this->mensagem('desconhecido');

        $this->actingAs($gestor)->get('/admin/diagnosticos')->assertOk()
            ->assertSee('desconhecido_sem_heartbeat')->assertSee('nao_habilitado_nao_instalado')->assertSee('Scheduler: desconhecido_sem_heartbeat')
            ->assertDontSee('nao-expor')->assertDontSee('NAO_EXPOR')->assertDontSee('segredo_interno')->assertDontSee('integracoes.example.com')->assertDontSee('nao-expor', false);
        $this->assertDatabaseHas('auditorias', ['acao' => 'diagnostico.consultado', 'usuario_id' => $gestor->id]);
        $this->actingAs($gestor)->get('/admin/diagnosticos?status=invalido')->assertOk()->assertSee('Filtro de status inválido')->assertSee('Mensagens (0)');

    }

    public function test_leitura_com_falha_de_trilha_nega_com_503(): void
    {
        $gestor = $this->gestor();
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'diagnostico.consultado') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        $this->actingAs($gestor)->get('/admin/diagnosticos')->assertStatus(503);
    }

    public function test_reprocessar_reutiliza_intencao_e_desconhecido_exige_reconciliacao(): void
    {
        $gestor = $this->gestor();
        $falha = $this->mensagem('falha', 'intencao-fixa-123');
        $this->actingAs($gestor)->post('/admin/diagnosticos/reprocessar', ['mensagem_id' => $falha->id])->assertRedirect();
        $this->assertSame('pendente', $falha->fresh()->status);
        $this->assertSame('intencao-fixa-123', $falha->fresh()->chave_idempotencia);
        Queue::assertPushed(EnviarMensagemJob::class, fn (EnviarMensagemJob $j): bool => $j->mensagemId === $falha->id);
        $this->assertDatabaseHas('auditorias', ['acao' => 'diagnostico.reprocessamento_solicitado', 'usuario_id' => $gestor->id]);

        $incerta = $this->mensagem('desconhecido');
        $this->actingAs($gestor)->post('/admin/diagnosticos/reprocessar', ['mensagem_id' => $incerta->id])->assertSessionHasErrors('mensagem_id');
        $this->assertSame('desconhecido', $incerta->fresh()->status);
        $this->actingAs($gestor)->post('/admin/diagnosticos/reconciliar', ['mensagem_id' => $incerta->id, 'resultado' => 'nao_enviado', 'evidencia_referencia' => 'ticket-123/comprovante'])->assertRedirect();
        $this->assertSame('falha', $incerta->fresh()->status);
        $this->actingAs($gestor)->post('/admin/diagnosticos/reconciliar', ['mensagem_id' => $incerta->id, 'resultado' => 'aceito', 'evidencia_referencia' => 'ticket-456'])->assertSessionHasErrors('mensagem_id');
        $outra = $this->mensagem('desconhecido');
        $this->actingAs($gestor)->post('/admin/diagnosticos/reconciliar', ['mensagem_id' => $outra->id, 'resultado' => 'aceito'])->assertSessionHasErrors('evidencia_referencia');
        $this->actingAs($gestor)->post('/admin/diagnosticos/reconciliar', ['mensagem_id' => $outra->id, 'resultado' => 'aceito', 'evidencia_referencia' => 'ticket-789'])->assertRedirect();
        $this->assertSame('aceito_tecnico', $outra->fresh()->status);
        $this->assertDatabaseHas('auditorias', ['acao' => 'diagnostico.reconciliado', 'usuario_id' => $gestor->id]);
        $this->actingAs($gestor)->post('/admin/diagnosticos/reprocessar', ['mensagem_id' => $incerta->id])->assertRedirect();
        $this->assertSame('pendente', $incerta->fresh()->status);
        $this->assertSame(3, MensagemSaida::query()->count());
    }

    public function test_paginacao_filtro_e_falha_de_trilha_nao_altera_estado(): void
    {
        $gestor = $this->gestor();
        for ($i = 0; $i < 27; $i++) {
            $this->mensagem('falha');
        }
        $visao = app(ConsultarExecucoes::class)->visao('falha', 2, 25);
        $this->assertSame(27, $visao['total']);
        $this->assertSame(2, count($visao['mensagens']));
        $this->assertSame(2, $visao['paginas']);
        $this->assertSame(0, $visao['contagens']['aceito_tecnico']);

        $alvo = MensagemSaida::query()->where('status', 'falha')->firstOrFail();
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'diagnostico.reprocessamento_solicitado') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(ConsultarExecucoes::class)->reprocessar($alvo->id, $gestor);
            $this->fail('Falha de trilha deve reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('falha', $alvo->fresh()->status);
    }

    public function test_falha_no_enfileiramento_do_reprocessamento_volta_para_falha(): void
    {
        $gestor = $this->gestor();
        $falha = $this->mensagem('falha');
        Queue::shouldReceive('push')->andThrow(new \RuntimeException('broker fora'));
        try {
            app(ConsultarExecucoes::class)->reprocessar($falha->id, $gestor);
            $this->fail('Falha de fila deve ser registrada.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('reprocessamento', $e->getMessage());
        }
        $this->assertSame('falha', $falha->fresh()->status);
        $this->assertStringContainsString('Falha ao enfileirar', (string) $falha->fresh()->erro_redigido);
        $this->assertDatabaseHas('auditorias', ['acao' => 'diagnostico.reprocessamento_agendamento_falhou', 'usuario_id' => $gestor->id]);
    }
}
