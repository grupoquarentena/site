<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\ConciliarMandatos;
use App\Jobs\ConciliarMandatos as ConciliarMandatosJob;
use App\Models\Auditoria;
use App\Models\ConfirmacaoServico;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\RegraServico;
use App\Models\Usuario;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConciliarMandatosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();

        if (RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->doesntExist()) {
            RegraServico::query()->create(['chave' => 'destituicao_duas_faltas_recaida', 'habilitada' => false]);
        }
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

    private function gestor(): Usuario
    {
        $pessoa = $this->pessoa('Gestor Manutencao');
        $usuario = $this->conta($pessoa, 'gestor-manut-'.Str::random(4).'@example.invalid');
        $this->designacaoAtiva($pessoa, 'CG', now()->subDays(2)->utc(), now()->addDays(30)->utc());

        return $usuario;
    }

    private function designacaoAtiva(Pessoa $pessoa, string $codigo, ?\DateTimeInterface $inicio = null, ?\DateTimeInterface $termino = null): DesignacaoServico
    {
        $encargo = Encargo::query()->where('codigo', $codigo)->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => $inicio ?? now()->subDays(2),
            'termino' => $termino ?? now()->addDays(30),
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $d;
    }

    public function test_manutencao_conclui_vencidos_uma_vez_sem_usuario_ficticio(): void
    {
        $gestor = $this->gestor();
        Queue::fake();
        $titular = $this->pessoa('Titular Vencido');
        $fim = now()->subHour()->utc();
        $vencida = $this->designacaoAtiva($titular, 'TR', now()->subDays(30)->utc(), $fim);
        $futura = $this->designacaoAtiva($this->pessoa('Titular Futuro'), 'CKI');
        $linhasAntes = DesignacaoServico::query()->count();

        $servico = app(ConciliarMandatos::class);
        $corr = (string) Str::uuid();
        $this->assertSame(1, $servico->concluirVencidos('job', $corr));
        $this->assertSame(0, $servico->concluirVencidos('job', $corr));

        $vencida->refresh();
        $this->assertSame('concluido', $vencida->status);
        $this->assertNull($vencida->terminado_por_usuario_id);
        $this->assertSame($fim->toIso8601String(), $vencida->efetivo_em?->toIso8601String());
        $this->assertNotNull($vencida->registrado_em);
        $this->assertSame(2, $vencida->revisao);
        $this->assertSame($linhasAntes, DesignacaoServico::query()->count());
        $this->assertSame('ativo', $futura->fresh()->status);

        $auditoria = Auditoria::query()->where('acao', 'mandato.encerrado')->firstOrFail();
        $this->assertSame('job', $auditoria->ator_tipo);
        $this->assertSame('job:conciliar-mandatos', $auditoria->ator_referencia);
        $this->assertSame($corr, $auditoria->correlacao_id);
        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->count());

        $this->assertFalse(app(Capacidades::class)->pode($titular->id, 'tesouraria'));
        $this->actingAs($gestor)->get('/admin/designacoes/vagas')->assertOk()->assertSee('VAGO');
    }

    public function test_policy_nega_por_data_mesmo_sem_scheduler(): void
    {
        $this->gestor();
        $titular = $this->pessoa('Titular Expirado Sem Job');
        $conta = $this->conta($titular, 'expirado-job@example.invalid');
        $d = $this->designacaoAtiva($titular, 'TR', now()->subDays(30)->utc(), now()->subDay()->utc());

        $this->assertSame('ativo', $d->status);
        $this->assertFalse(app(Capacidades::class)->pode($titular->id, 'tesouraria'));
        $this->actingAs($conta)->get('/admin/designacoes')->assertForbidden();
        $this->actingAs($conta)->get('/admin/manutencao')->assertForbidden();
    }

    public function test_job_processa_vencidos_e_confirmacoes_pendentes(): void
    {
        $this->gestor();
        Queue::fake();
        $titular = $this->pessoa('Titular Job');
        $vencida = $this->designacaoAtiva($titular, 'TR', now()->subDays(30)->utc(), now()->subDay()->utc());

        (new ConciliarMandatosJob((string) Str::uuid()))->handle(app(ConciliarMandatos::class));
        $this->assertSame('concluido', $vencida->fresh()->status);
        Queue::assertPushed(ConciliarMandatosJob::class, 0);
    }

    public function test_confirmacao_exige_regra_habilitada_autoridade_distinta_e_aplica_uma_vez(): void
    {
        $gestor = $this->gestor();
        Queue::fake();
        config(['identidade.confirmadores_d5' => ['Conselho Fiscal NA']]);
        $titular = $this->pessoa('Titular Confirmacao');
        $designacao = $this->designacaoAtiva($titular, 'TR');
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();

        // Regra inicia desabilitada: registro negado.
        $this->actingAs($gestor)->post('/admin/manutencao/confirmacoes', [
            'designacao_id' => $designacao->id,
            'regra_id' => $regra->id,
            'confirmador_ref' => 'Conselho Fiscal NA',
            'referencia' => 'ATA-2026-010',
            'motivo' => 'Duas faltas injustificadas confirmadas',
        ])->assertSessionHasErrors('designacao_id');
        $this->assertSame(0, ConfirmacaoServico::query()->count());

        // Habilitação institucional explícita (versionada).
        $this->actingAs($gestor)->patch('/admin/manutencao/regras/'.$regra->id, [
            'habilitada' => '1',
            'decisao_ref' => 'DELIB-REG-001',
            'confirmo_ciencia' => '1',
        ])->assertRedirect(route('admin.manutencao.index'));
        $regra->refresh();
        $this->assertTrue($regra->habilitada);
        $this->assertSame(2, $regra->revisao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'regra.actualizada', 'entidade_id' => (string) $regra->id]);

        // Autoconfirmação (autoridade = próprio operador) negada.
        $this->actingAs($gestor)->post('/admin/manutencao/confirmacoes', [
            'designacao_id' => $designacao->id,
            'regra_id' => $regra->id,
            'confirmador_ref' => 'Gestor Manutencao',
            'referencia' => 'ATA-2026-010',
            'motivo' => 'Tentativa de autoconfirmação',
        ])->assertSessionHasErrors('confirmador_ref');

        // Autoridade não homologada negada.
        $this->actingAs($gestor)->post('/admin/manutencao/confirmacoes', [
            'designacao_id' => $designacao->id,
            'regra_id' => $regra->id,
            'confirmador_ref' => 'Qualquer Pessoa',
            'referencia' => 'ATA-2026-010',
            'motivo' => 'Autoridade não homologada',
        ])->assertSessionHasErrors('confirmador_ref');
        $this->assertSame(0, ConfirmacaoServico::query()->count());

        // Confirmação válida emitida por autoridade distinta do registrador.
        $this->actingAs($gestor)->post('/admin/manutencao/confirmacoes', [
            'designacao_id' => $designacao->id,
            'regra_id' => $regra->id,
            'confirmador_ref' => 'Conselho Fiscal NA',
            'referencia' => 'ATA-2026-010',
            'motivo' => 'Duas faltas injustificadas confirmadas',
        ])->assertRedirect(route('admin.manutencao.index'));
        Queue::assertPushed(ConciliarMandatosJob::class, 1);

        $confirmacao = ConfirmacaoServico::query()->firstOrFail();
        $this->assertSame('pendente', $confirmacao->estado);
        $this->assertSame(2, $confirmacao->versao_regra);
        $this->assertSame($gestor->id, $confirmacao->registrado_por_usuario_id);
        $this->assertSame('Conselho Fiscal NA', $confirmacao->confirmador_ref);
        $this->assertDatabaseHas('auditorias', ['acao' => 'confirmacao.registrada', 'entidade_id' => (string) $confirmacao->id]);

        // Aplicação idempotente por job/serviço.
        $servico = app(ConciliarMandatos::class);
        $corrAplica = (string) Str::uuid();
        $this->assertInstanceOf(DesignacaoServico::class, $servico->processarConfirmacao($confirmacao->id, 'job', $corrAplica));
        $this->assertNull($servico->processarConfirmacao($confirmacao->id, 'job', $corrAplica));

        $confirmacao->refresh();
        $this->assertSame('aplicada', $confirmacao->estado);
        $this->assertNotNull($confirmacao->processado_em);
        $this->assertSame(2, $confirmacao->revisao);

        $designacao->refresh();
        $this->assertSame('destituido', $designacao->status);
        $this->assertNull($designacao->terminado_por_usuario_id);
        $this->assertSame('Duas faltas injustificadas confirmadas', $designacao->motivo_termino);
        $this->assertSame('ATA-2026-010', $designacao->fundamento_ref);
        $this->assertSame('job', Auditoria::query()->where('acao', 'mandato.encerrado')->firstOrFail()->ator_tipo);
        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->count());
        $this->assertSame(1, Auditoria::query()->where('acao', 'confirmacao.aplicada')->count());
        $this->assertFalse(app(Capacidades::class)->pode($titular->id, 'tesouraria'));

        $this->actingAs($gestor)->post('/admin/manutencao/'.$confirmacao->id.'/reprocessar')
            ->assertRedirect(route('admin.manutencao.index'));
        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->count());
    }

    public function test_cancelamento_e_versao_superada_impedem_efeito(): void
    {
        $gestor = $this->gestor();
        Queue::fake();
        config(['identidade.confirmadores_d5' => ['Conselho Fiscal NA']]);
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();
        $servico = app(ConciliarMandatos::class);
        $servico->habilitarRegra($regra->id, true, 'DELIB-REG-002', true, $gestor);
        $regra->refresh();

        $d1 = $this->designacaoAtiva($this->pessoa('Titular Cancelado'), 'TR');
        $c1 = $servico->criarConfirmacao($d1->id, $regra->id, 'Conselho Fiscal NA', 'ATA-1', 'Fato confirmado', $gestor);
        $this->actingAs($gestor)->post('/admin/manutencao/'.$c1->id.'/cancelar', ['motivo' => 'Registro equivocado'])
            ->assertRedirect(route('admin.manutencao.index'));
        $this->assertSame('cancelada', $c1->fresh()->estado);
        $this->assertNull($servico->processarConfirmacao($c1->id));
        $this->assertSame('ativo', $d1->fresh()->status);
        $this->assertSame(0, Auditoria::query()->where('acao', 'mandato.encerrado')->count());

        $d2 = $this->designacaoAtiva($this->pessoa('Titular Versao'), 'CKI');
        $c2 = $servico->criarConfirmacao($d2->id, $regra->id, 'Conselho Fiscal NA', 'ATA-2', 'Fato confirmado', $gestor);
        // Nova revisão da regra supera a versão da confirmação pendente.
        $servico->habilitarRegra($regra->id, true, 'DELIB-REG-003', true, $gestor);
        $this->assertNull($servico->processarConfirmacao($c2->id));
        $this->assertSame('cancelada', $c2->fresh()->estado);
        $this->assertSame('ativo', $d2->fresh()->status);
        $this->assertDatabaseHas('auditorias', ['acao' => 'confirmacao.obsoleta', 'entidade_id' => (string) $c2->id]);

        // Cancelar confirmação já aplicada/obsoleta é negado.
        $this->actingAs($gestor)->post('/admin/manutencao/'.$c2->id.'/cancelar', ['motivo' => 'Tarde demais'])
            ->assertSessionHasErrors('motivo');
    }

    public function test_recuperacao_por_executar_processa_confirmacao_sem_dispatch(): void
    {
        $gestor = $this->gestor();
        Queue::fake();
        config(['identidade.confirmadores_d5' => ['Conselho Fiscal NA']]);
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();
        $servico = app(ConciliarMandatos::class);
        $servico->habilitarRegra($regra->id, true, 'DELIB-REG-004', true, $gestor);
        $d = $this->designacaoAtiva($this->pessoa('Titular Recuperado'), 'TR');
        $c = $servico->criarConfirmacao($d->id, $regra->id, 'Conselho Fiscal NA', 'ATA-3', 'Fato confirmado', $gestor);
        $vencida = $this->designacaoAtiva($this->pessoa('Titular Recuperado Vencido'), 'CKI', now()->subDays(20)->utc(), now()->subHour()->utc());
        Queue::assertPushed(ConciliarMandatosJob::class, 0);

        $this->actingAs($gestor)->post('/admin/manutencao/executar')->assertRedirect(route('admin.manutencao.index'));

        $this->assertSame('aplicada', $c->fresh()->estado);
        $this->assertSame('destituido', $d->fresh()->status);
        $this->assertSame('concluido', $vencida->fresh()->status);
        $this->assertSame(2, Auditoria::query()->where('acao', 'mandato.encerrado')->count());
    }

    public function test_revalidacao_d5_na_aplicacao_e_leitura_sensivel_auditada(): void
    {
        $gestor = $this->gestor();
        Queue::fake();
        config(['identidade.confirmadores_d5' => ['Conselho Fiscal NA']]);
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();
        $servico = app(ConciliarMandatos::class);
        $servico->habilitarRegra($regra->id, true, 'DELIB-REG-005', true, $gestor);
        $regra->refresh();

        $d = $this->designacaoAtiva($this->pessoa('Titular D5 Revalidado'), 'TR');
        $c = $servico->criarConfirmacao($d->id, $regra->id, 'Conselho Fiscal NA', 'ATA-SECRETA-1', 'Fato confirmado', $gestor);
        $this->assertSame('pendente', $c->estado);

        // A trilha não guarda o conteúdo da referência restrita.
        $auditoriaRegistro = Auditoria::query()->where('acao', 'confirmacao.registrada')->firstOrFail();
        $this->assertStringNotContainsString('ATA-SECRETA-1', json_encode($auditoriaRegistro->depois_redigido));

        // Homologação removida antes da aplicação: efeito negado e confirmação cancelada.
        config(['identidade.confirmadores_d5' => []]);
        $this->assertNull($servico->processarConfirmacao($c->id));
        $this->assertSame('cancelada', $c->fresh()->estado);
        $this->assertSame('ativo', $d->fresh()->status);
        $this->assertDatabaseHas('auditorias', ['acao' => 'confirmacao.obsoleta', 'entidade_id' => (string) $c->id]);

        // Homologação restaurada: nova confirmação é aceita; a leitura da tela é auditada sem conteúdo.
        config(['identidade.confirmadores_d5' => ['Conselho Fiscal NA']]);
        $c2 = $servico->criarConfirmacao($d->id, $regra->id, 'Conselho Fiscal NA', 'ATA-SECRETA-2', 'Fato confirmado', $gestor);
        $this->actingAs($gestor)->get('/admin/manutencao')->assertOk();
        $this->assertDatabaseHas('auditorias', ['acao' => 'manutencao.leitura_sensivel', 'usuario_id' => $gestor->id]);
        $auditoriaLeitura = Auditoria::query()->where('acao', 'manutencao.leitura_sensivel')->firstOrFail();
        $this->assertStringNotContainsString('ATA-SECRETA-2', json_encode($auditoriaLeitura->depois_redigido));

        $this->assertInstanceOf(DesignacaoServico::class, $servico->processarConfirmacao($c2->id));
        $this->assertSame('destituido', $d->fresh()->status);
    }

    public function test_negativas_de_acesso_e_payload(): void
    {
        $gestor = $this->gestor();
        Queue::fake();
        $d = $this->designacaoAtiva($this->pessoa('Titular Negado'), 'TR');
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();

        $this->get('/admin/manutencao')->assertRedirect(route('entrar.form'));

        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-manut@example.invalid');
        $this->actingAs($comum)->get('/admin/manutencao')->assertForbidden();
        $this->actingAs($comum)->post('/admin/manutencao/executar')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'manutencao.acesso.negado', 'usuario_id' => $comum->id]);

        $this->actingAs($gestor)->post('/admin/manutencao/confirmacoes', [
            'designacao_id' => $d->id,
            'regra_id' => $regra->id,
            'confirmador_ref' => 'Conselho Fiscal NA',
            'referencia' => 'ATA-9',
            'motivo' => 'Teste',
            'papel' => 'CG',
        ])->assertSessionHasErrors('papel');

        $this->actingAs($gestor)->patch('/admin/manutencao/regras/'.$regra->id, [
            'habilitada' => '1',
        ])->assertSessionHasErrors(['decisao_ref', 'confirmo_ciencia']);

        $this->actingAs($gestor)->patch('/admin/manutencao/regras/'.$regra->id, [
            'habilitada' => '1',
            'decisao_ref' => 'DELIB',
            'confirmo_ciencia' => '1',
            'poderes' => 'x',
        ])->assertSessionHasErrors('poderes');

        $this->assertFalse($regra->fresh()->habilitada);
        $this->actingAs($gestor)->get('/admin/manutencao')->assertOk()->assertSee('desabilitada');
    }
}
