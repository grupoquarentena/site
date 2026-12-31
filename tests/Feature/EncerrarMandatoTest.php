<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\TestCase;

class EncerrarMandatoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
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
        $pessoa = $this->pessoa('Gestor Encerramento');
        $usuario = $this->conta($pessoa, 'gestor-enc2-'.Str::random(4).'@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => now()->subDays(2),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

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

    public function test_anonimo_e_sem_encargo_sao_negados_com_evento(): void
    {
        $alvo = $this->designacaoAtiva($this->pessoa('Titular X'), 'TR');
        $this->get('/admin/encerramentos/'.$alvo->id)->assertRedirect(route('entrar.form'));

        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-enc2@example.invalid');
        $this->actingAs($comum)->get('/admin/encerramentos/'.$alvo->id)->assertForbidden();
        $this->actingAs($comum)->post('/admin/encerramentos/'.$alvo->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Tentativa',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertForbidden();

        $this->assertDatabaseHas('auditorias', ['acao' => 'mandato.acesso.negado', 'usuario_id' => $comum->id]);
        $this->assertSame('ativo', $alvo->fresh()->status);
    }

    public function test_conclusao_somente_apos_o_fim_previsto(): void
    {
        $gestor = $this->gestor();
        $futura = $this->designacaoAtiva($this->pessoa('Titular Futuro'), 'TR');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$futura->id, [
            'estado_final' => 'concluido',
            'motivo' => 'Fim do mandato',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('estado_final');
        $this->assertSame('ativo', $futura->fresh()->status);

        $fimPrevisto = now()->subDay()->utc();
        $passada = $this->designacaoAtiva($this->pessoa('Titular Passado'), 'CKI', now()->subDays(30)->utc(), $fimPrevisto);
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$passada->id, [
            'estado_final' => 'concluido',
            'motivo' => 'Fim do período previsto',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertRedirect(route('admin.designacoes.show', $passada));

        $passada->refresh();
        $this->assertSame('concluido', $passada->status);
        $this->assertSame($fimPrevisto->toIso8601String(), $passada->efetivo_em?->toIso8601String());
        $this->assertNotNull($passada->registrado_em);
        $this->assertSame($gestor->id, $passada->terminado_por_usuario_id);
        $this->assertFalse(app(Capacidades::class)->pode($passada->pessoa_id, 'kit_ingresso'));
    }

    public function test_entrega_revoga_imediatamente_sem_afetar_outro_mandato_nem_login(): void
    {
        $gestor = $this->gestor();
        $titular = $this->pessoa('Pessoa Dois Mandatos');
        $conta = $this->conta($titular, 'doismandatos@example.invalid');
        $tr = $this->designacaoAtiva($titular, 'TR');
        $this->designacaoAtiva($titular, 'CKI');

        $capacidades = app(Capacidades::class);
        $this->assertTrue($capacidades->pode($titular->id, 'tesouraria'));
        $this->assertTrue($capacidades->pode($titular->id, 'kit_ingresso'));

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$tr->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Renúncia confirmada',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertRedirect(route('admin.designacoes.show', $tr));

        $tr->refresh();
        $this->assertSame('entregue', $tr->status);
        $this->assertSame(2, $tr->revisao);
        $this->assertNotNull($tr->efetivo_em);
        $this->assertNotNull($tr->registrado_em);
        $this->assertFalse($capacidades->pode($titular->id, 'tesouraria'));
        $this->assertTrue($capacidades->pode($titular->id, 'kit_ingresso'));

        // Conta pessoal continua autenticável (fim de mandato não bloqueia login).
        $this->post('/sair');
        $this->post('/entrar', ['email' => 'doismandatos@example.invalid', 'password' => 'uma-senha-segura'])
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($conta);
    }

    public function test_destituicao_exige_d5_e_fundamento_restrito(): void
    {
        $gestor = $this->gestor();
        $d = $this->designacaoAtiva($this->pessoa('Titular Destituido'), 'TR');

        config(['identidade.destituicao_habilitada' => false]);
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'destituido',
            'motivo' => 'Deliberação',
            'fundamento_ref' => 'ATA-001',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertStatus(503);
        $this->assertSame('ativo', $d->fresh()->status);

        config(['identidade.destituicao_habilitada' => true]);
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'destituido',
            'motivo' => 'Deliberação institucional',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('fundamento_ref');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'destituido',
            'motivo' => 'Deliberação institucional',
            'fundamento_ref' => 'ATA-RESTRITA-007',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertRedirect(route('admin.designacoes.show', $d));

        $d->refresh();
        $this->assertSame('destituido', $d->status);
        $this->assertSame('ATA-RESTRITA-007', $d->fundamento_ref);
        $auditoria = Auditoria::query()->where('acao', 'mandato.encerrado')->firstOrFail();
        $this->assertSame('Deliberação institucional', $auditoria->justificativa);
    }

    public function test_repeticao_idempotente_e_conflito_divergente(): void
    {
        $gestor = $this->gestor();
        $d = $this->designacaoAtiva($this->pessoa('Titular Repetido'), 'TR');

        $payload = [
            'estado_final' => 'entregue',
            'motivo' => 'Renúncia',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ];
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, $payload)->assertRedirect();
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, $payload)->assertRedirect();

        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->count());
        $this->assertSame(2, $d->fresh()->revisao);

        // Repetição divergente (mesmo estado, motivo diferente) não é aceita como idempotente.
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Outro motivo qualquer',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'concluido',
            'motivo' => 'Tentativa divergente',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');
        $this->assertSame('entregue', $d->fresh()->status);
    }

    public function test_conclusao_na_fronteira_exata_do_fim_previsto(): void
    {
        $gestor = $this->gestor();
        $fim = now()->utc()->startOfSecond();
        $d = $this->designacaoAtiva($this->pessoa('Titular Fronteira'), 'TR', now()->subDays(10)->utc(), $fim);
        $antes = $fim->copy()->subSecond();

        Carbon::setTestNow($antes);
        CarbonImmutable::setTestNow($antes);
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'concluido',
            'motivo' => 'Um segundo antes do fim',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('estado_final');
        $this->assertSame('ativo', $d->fresh()->status);

        Carbon::setTestNow($fim);
        CarbonImmutable::setTestNow($fim);
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'concluido',
            'motivo' => 'No instante do fim',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertRedirect(route('admin.designacoes.show', $d));
        $this->assertSame('concluido', $d->fresh()->status);
        $this->assertSame($fim->toIso8601String(), $d->fresh()->efetivo_em?->toIso8601String());
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    public function test_negativas_por_motivo_confirmacao_estado_e_payload(): void
    {
        $gestor = $this->gestor();
        $d = $this->designacaoAtiva($this->pessoa('Titular Negado'), 'TR');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'entregue',
            'motivo' => '',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('motivo');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Renúncia',
            'revisao' => 1,
        ])->assertSessionHasErrors('confirmo_ciencia');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'suspenso',
            'motivo' => 'Estado proibido',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('estado_final');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$d->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Renúncia',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
            'papel' => 'CG',
        ])->assertSessionHasErrors('papel');

        $this->assertSame('ativo', $d->fresh()->status);
        $this->assertSame(0, Auditoria::query()->where('acao', 'mandato.encerrado')->count());
    }

    public function test_autoencerramento_da_ultima_autoridade_e_permitido_e_retira_capacidade(): void
    {
        $gestor = $this->gestor();
        $cg = DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->firstOrFail();

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$cg->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Fim do serviço',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertRedirect(route('admin.designacoes.show', $cg));

        // Próxima operação protegida já nega a capacidade encerrada, sem logout forçado.
        $this->actingAs($gestor)->get('/admin/designacoes')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'designacao.acesso.negado']);
    }
}
