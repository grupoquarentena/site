<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Reunioes\ManterAgenda;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\GerirEscala;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\EscalaReuniao;
use App\Models\HorarioReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

class EscalaTest extends TestCase
{
    private Usuario $gestor;

    private Usuario $lia;

    private Usuario $rui;

    private Usuario $bia;

    private DesignacaoServico $dLia;

    private DesignacaoServico $dRui;

    private DesignacaoServico $dBia;

    private Encargo $rsg;

    private OcorrenciaReuniao $ocorrencia;

    private string $dataLocal;

    protected function setUp(): void
    {
        parent::setUp();
        $agora = CarbonImmutable::parse('2026-12-31 20:30:00', 'America/Bahia');
        Carbon::setTestNow($agora);
        CarbonImmutable::setTestNow($agora);
        app(CatalogoEncargos::class)->garantir();
        $this->rsg = Encargo::query()->where('codigo', 'RSG')->firstOrFail();

        $gp = $this->pessoa('Gestor Escala', 'gestor-escala@example.invalid');
        $this->gestor = $this->conta($gp, 'gestor-escala@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $this->designar($gp, $cg);

        $pLia = $this->pessoa('Lia Dupla', 'lia@example.invalid');
        $pRui = $this->pessoa('Rui Dupla', 'rui@example.invalid');
        $pBia = $this->pessoa('Bia Subst', 'bia@example.invalid');
        $this->lia = $this->conta($pLia, 'lia@example.invalid');
        $this->rui = $this->conta($pRui, 'rui@example.invalid');
        $this->bia = $this->conta($pBia, 'bia@example.invalid');
        $this->dLia = $this->designar($pLia, $this->rsg);
        $this->dRui = $this->designar($pRui, $this->rsg);
        $this->dBia = $this->designar($pBia, $this->rsg);

        $agenda = app(ManterAgenda::class);
        $tipo = $agenda->criarTipo('Reunião diária', 'online', 'fechada', $this->gestor);
        $reuniao = $agenda->criarReuniao('Grupo QuarenteNA', $tipo->id, [], $this->gestor);
        $dia = $agora->dayOfWeekIso;
        $this->dataLocal = $agora->format('Y-m-d');
        $horario = $agenda->criarHorario($reuniao->id, $this->rsg->id, $dia, '20:00', '22:00', 'America/Bahia', $this->gestor);
        $this->ocorrencia = $agenda->obterOuCriarOcorrencia($horario->id, $this->dataLocal);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function pessoa(string $nome, string $email): Pessoa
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

    private function designar(Pessoa $pessoa, Encargo $encargo): DesignacaoServico
    {
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => '2026-12-01T03:00:00+00:00',
            'termino' => '2027-03-01T03:00:00+00:00',
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $d->refresh();
    }

    private function escalarPadrao(): void
    {
        $this->actingAs($this->gestor)->put('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala', [
            'designacao_fala_id' => $this->dLia->id,
            'designacao_chat_id' => $this->dRui->id,
            'aptidao_fala_ref' => 'APT-LIA-01',
            'aptidao_chat_ref' => 'APT-RUI-01',
            'motivo' => 'Escala semanal aprovada',
        ])->assertRedirect(route('admin.escalas.show', $this->ocorrencia));
    }

    public function test_escala_inicial_visao_restrita_e_negativas(): void
    {
        $comum = $this->conta($this->pessoa('Pessoa Comum Escala', 'comum-escala@example.invalid'), 'comum-escala@example.invalid');

        $this->get('/admin/escalas')->assertRedirect(route('entrar.form'));
        $this->actingAs($comum)->get('/admin/escalas')->assertForbidden();
        $this->actingAs($comum)->get('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'escala.acesso.negado', 'usuario_id' => $comum->id]);

        $this->actingAs($this->gestor)->get('/admin')->assertOk()->assertSee('Escalas');
        $this->actingAs($this->gestor)->get('/admin/escalas')->assertOk()->assertSee('Grupo QuarenteNA')->assertSee('pendente');

        $this->escalarPadrao();
        $this->assertSame(2, EscalaReuniao::query()->count());
        $fala = EscalaReuniao::query()->where('funcao', 'fala')->firstOrFail();
        $chat = EscalaReuniao::query()->where('funcao', 'chat')->firstOrFail();
        $this->assertSame($this->dLia->pessoa_id, $fala->pessoa_id);
        $this->assertSame($this->lia->id, $fala->usuario_id);
        $this->assertSame($this->dRui->pessoa_id, $chat->pessoa_id);
        $this->assertSame(1, $fala->versao);
        $this->assertTrue($fala->inicio_utc->equalTo($this->ocorrencia->inicio_utc));
        $this->assertTrue($fala->fim_utc->equalTo($this->ocorrencia->fim_utc));
        $this->assertNull($fala->anterior_id);
        $this->assertSame($this->gestor->id, $fala->autor_id);
        $this->assertDatabaseHas('auditorias', ['acao' => 'escala_reuniao.criada', 'entidade_id' => (string) $fala->id]);

        $this->actingAs($this->gestor)->get('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala')->assertOk()
            ->assertSee('Lia Dupla')->assertSee('Rui Dupla')->assertSee('APT-LIA-01')->assertSee('completa')
            ->assertDontSee('lia@example.invalid');

        // Integrante vê apenas a própria ocorrência; não lista o conjunto institucional.
        $this->actingAs($this->lia)->get('/admin/escalas')->assertForbidden();
        $this->actingAs($this->lia)->get('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala')->assertOk()->assertSee('Lia Dupla')->assertDontSee('Pessoa Comum Escala');

        // Outra ocorrência (mesma semana seguinte) não é visível para Lia.
        $agenda = app(ManterAgenda::class);
        $horario = HorarioReuniao::query()->firstOrFail();
        $outra = $agenda->obterOuCriarOcorrencia($horario->id, CarbonImmutable::parse($this->dataLocal)->addWeek()->format('Y-m-d'));
        $this->assertNotSame($this->ocorrencia->id, $outra->id);
        $this->actingAs($this->lia)->get('/admin/ocorrencias/'.$outra->id.'/escala')->assertForbidden();

        // Repetir escala, mesma pessoa nas duas funções e designação de outro encargo são recusados.
        $this->actingAs($this->gestor)->put('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala', [
            'designacao_fala_id' => $this->dLia->id, 'designacao_chat_id' => $this->dRui->id,
            'aptidao_fala_ref' => 'APT-LIA-01', 'aptidao_chat_ref' => 'APT-RUI-01', 'motivo' => 'Repetir',
        ])->assertSessionHasErrors('escala');
        $this->assertSame(2, EscalaReuniao::query()->count());

        $this->assertSame(2, EscalaReuniao::query()->where('ocorrencia_id', $this->ocorrencia->id)->whereNull('substituida_em')->count());
        $this->assertSame(2, EscalaReuniao::query()->where('ocorrencia_id', $this->ocorrencia->id)->whereNull('substituida_em')->distinct('pessoa_id')->count('pessoa_id'));
    }

    public function test_designacoes_invalidas_conta_inativa_e_mesma_pessoa_sao_recusadas(): void
    {
        // Sem escala ainda: testar via serviço para não conflitar com a escala existente.
        $servico = app(GerirEscala::class);

        // Mesma pessoa nas duas funções.
        try {
            $servico->escalar($this->ocorrencia->id, $this->dLia->id, $this->dLia->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Mesma pessoa deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        // Designação de outro encargo.
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $dOutro = DesignacaoServico::query()->where('encargo_id', $cg->id)->firstOrFail();
        try {
            $servico->escalar($this->ocorrencia->id, $dOutro->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Encargo diferente deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        // Pessoa sem conta ativa.
        $pSem = $this->pessoa('Sem Conta Dupla', 'sem-conta@example.invalid');
        $dSem = $this->designar($pSem, $this->rsg);
        try {
            $servico->escalar($this->ocorrencia->id, $dSem->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Sem conta ativa deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        // Aptidão vazia / inválida.
        foreach (['', '  ', '<script>'] as $ref) {
            try {
                $servico->escalar($this->ocorrencia->id, $this->dLia->id, $this->dRui->id, $ref, 'APT-2', 'Teste', $this->gestor);
                $this->fail('Aptidão inválida deveria falhar.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, EscalaReuniao::query()->count());

        // Designação encerrada (status) e designação fora do período.
        $this->dLia->update(['status' => 'entregue']);
        try {
            $servico->escalar($this->ocorrencia->id, $this->dLia->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Designação encerrada deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $pFuturo = $this->pessoa('Futuro Dupla', 'futuro-escala@example.invalid');
        $this->conta($pFuturo, 'futuro-escala@example.invalid');
        $dFuturo = DesignacaoServico::query()->create([
            'pessoa_id' => $pFuturo->id, 'encargo_id' => $this->rsg->id,
            'inicio' => '2027-02-01T03:00:00+00:00', 'termino' => '2027-04-01T03:00:00+00:00', 'status' => 'ativo',
        ]);
        $dFuturo->forceFill(['revisao' => 1])->save();
        try {
            $servico->escalar($this->ocorrencia->id, $dFuturo->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Designação fora do período deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, EscalaReuniao::query()->count());
    }

    public function test_pessoa_inativa_e_designacao_de_outro_horario_sao_recusadas(): void
    {
        $servico = app(GerirEscala::class);

        // Pessoa inativa com designação ativa e conta ativa é recusada.
        $pInativa = $this->pessoa('Inativa Dupla', 'inativa-escala@example.invalid');
        $this->conta($pInativa, 'inativa-escala@example.invalid');
        $dInativa = $this->designar($pInativa, $this->rsg);
        $pInativa->update(['ativo' => false]);
        try {
            $servico->escalar($this->ocorrencia->id, $dInativa->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Pessoa inativa deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        // Designação vinculada a outro horário do mesmo encargo é recusada.
        $agenda = app(ManterAgenda::class);
        $horario = HorarioReuniao::query()->firstOrFail();
        $outroHorario = $agenda->criarHorario($horario->reuniao_id, $this->rsg->id, 5, '10:00', '11:00', 'America/Bahia', $this->gestor);
        $this->dBia->update(['horario_reuniao_id' => $outroHorario->id]);
        try {
            $servico->escalar($this->ocorrencia->id, $this->dBia->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Designação de outro horário deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, EscalaReuniao::query()->count());
    }

    public function test_alternancia_permuta_atomica_janela_e_negativas_de_terceiro(): void
    {
        $this->escalarPadrao();
        $oldFala = EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail();
        $oldChat = EscalaReuniao::query()->where('funcao', 'chat')->whereNull('substituida_em')->firstOrFail();

        // Integrante (Lia) alterna dentro da janela.
        $this->actingAs($this->lia)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/alternar', [
            'versao_fala' => 1, 'versao_chat' => 1, 'motivo' => 'Troca combinada',
        ])->assertRedirect(route('admin.escalas.show', $this->ocorrencia));

        $novoFala = EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail();
        $novoChat = EscalaReuniao::query()->where('funcao', 'chat')->whereNull('substituida_em')->firstOrFail();
        $this->assertSame($this->dRui->pessoa_id, $novoFala->pessoa_id);
        $this->assertSame($this->dLia->pessoa_id, $novoChat->pessoa_id);
        $this->assertSame(2, $novoFala->versao);
        $this->assertSame(2, $novoChat->versao);
        $this->assertSame($oldChat->id, $novoFala->anterior_id);
        $this->assertSame($oldFala->id, $novoChat->anterior_id);
        $this->assertNotNull($oldFala->fresh()->substituida_em);
        $this->assertNotNull($oldChat->fresh()->substituida_em);
        $this->assertSame(4, EscalaReuniao::query()->count());
        $this->assertSame(2, EscalaReuniao::query()->whereNull('substituida_em')->count());
        $this->assertSame(2, Auditoria::query()->where('acao', 'escala_reuniao.alterada')->count());

        // Terceiro (Bia) não alterna por endpoint nem por ID.
        $this->actingAs($this->bia)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/alternar', [
            'versao_fala' => 2, 'versao_chat' => 2,
        ])->assertForbidden();
        $this->assertSame($this->dRui->pessoa_id, EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail()->pessoa_id);

        // Versão obsoleta é recusada (gestor, fora de janela mesmo).
        $this->actingAs($this->gestor)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/alternar', [
            'versao_fala' => 1, 'versao_chat' => 1,
        ])->assertSessionHasErrors('escala');
        $this->assertSame(2, EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail()->versao);

        // Fora da janela: Lia é negada; gestor vigente permanece autorizado.
        Carbon::setTestNow(CarbonImmutable::parse('2027-01-01 00:30:00', 'America/Bahia'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 00:30:00', 'America/Bahia'));
        $this->actingAs($this->lia)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/alternar', [
            'versao_fala' => 2, 'versao_chat' => 2,
        ])->assertForbidden();
        $this->actingAs($this->gestor)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/alternar', [
            'versao_fala' => 2, 'versao_chat' => 2, 'motivo' => 'Ajuste do gestor',
        ])->assertRedirect(route('admin.escalas.show', $this->ocorrencia));
        $this->assertSame($this->dLia->pessoa_id, EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail()->pessoa_id);
        $this->assertSame($this->dRui->pessoa_id, EscalaReuniao::query()->where('funcao', 'chat')->whereNull('substituida_em')->firstOrFail()->pessoa_id);

        // Dupla incompleta não alterna (nova ocorrência sem escala).
        $agenda = app(ManterAgenda::class);
        $outra = $agenda->obterOuCriarOcorrencia(HorarioReuniao::query()->firstOrFail()->id, CarbonImmutable::parse($this->dataLocal)->addWeek()->format('Y-m-d'));
        try {
            app(GerirEscala::class)->alternar($outra->id, 1, 1, null, $this->gestor);
            $this->fail('Dupla incompleta deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_substituicao_isolada_e_negativas(): void
    {
        $this->escalarPadrao();
        $origFala = EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail();
        $origChat = EscalaReuniao::query()->where('funcao', 'chat')->whereNull('substituida_em')->firstOrFail();

        // Integrante não substitui.
        $this->actingAs($this->lia)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/substituir', [
            'funcao' => 'fala', 'designacao_servico_id' => $this->dBia->id, 'aptidao_ref' => 'APT-BIA', 'versao' => 1, 'motivo' => 'Tentativa',
        ])->assertForbidden();

        // Gestor substitui somente a fala; chat permanece intacto.
        $this->actingAs($this->gestor)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/substituir', [
            'funcao' => 'fala', 'designacao_servico_id' => $this->dBia->id, 'aptidao_ref' => 'APT-BIA-01', 'versao' => 1, 'motivo' => 'Imprevisto da titular',
        ])->assertRedirect(route('admin.escalas.show', $this->ocorrencia));

        $novoFala = EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail();
        $chatAtual = EscalaReuniao::query()->where('funcao', 'chat')->whereNull('substituida_em')->firstOrFail();
        $this->assertSame($this->dBia->pessoa_id, $novoFala->pessoa_id);
        $this->assertSame(2, $novoFala->versao);
        $this->assertSame($origFala->id, $novoFala->anterior_id);
        $this->assertSame('Imprevisto da titular', $novoFala->motivo);
        $this->assertNotNull($origFala->fresh()->substituida_em);
        $this->assertSame($origChat->id, $chatAtual->id);
        $this->assertSame(1, $chatAtual->versao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'escala_reuniao.alterada', 'entidade_id' => (string) $novoFala->id]);

        // Histórico: motivo livre restrito ao gestor; integrante vê rótulo genérico.
        $this->actingAs($this->lia)->get('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala')->assertForbidden();
        $this->actingAs($this->bia)->get('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala')->assertOk()
            ->assertSee('motivo restrito')->assertDontSee('Escala semanal aprovada');
        $this->actingAs($this->gestor)->get('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala')->assertOk()
            ->assertSee('Escala semanal aprovada');

        // Entrante já ocupando a outra função (Rui) é recusado; versão obsoleta é recusada.
        $this->actingAs($this->gestor)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/substituir', [
            'funcao' => 'fala', 'designacao_servico_id' => $this->dRui->id, 'aptidao_ref' => 'APT-RUI', 'versao' => 2, 'motivo' => 'Conflito',
        ])->assertSessionHasErrors('escala');
        $this->actingAs($this->gestor)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/substituir', [
            'funcao' => 'fala', 'designacao_servico_id' => $this->dLia->id, 'aptidao_ref' => 'APT-LIA', 'versao' => 1, 'motivo' => 'Conflito de versão',
        ])->assertSessionHasErrors('escala');

        // Ocorrência cancelada não aceita substituição.
        app(ManterAgenda::class)->cancelarOcorrencia($this->ocorrencia->id, 'Cancelada para teste', 1, $this->gestor);
        $this->actingAs($this->gestor)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/substituir', [
            'funcao' => 'chat', 'designacao_servico_id' => $this->dLia->id, 'aptidao_ref' => 'APT-LIA', 'versao' => 1, 'motivo' => 'Após cancelamento',
        ])->assertSessionHasErrors('escala');
        $this->assertSame(3, EscalaReuniao::query()->count());
    }

    public function test_vigencia_encerrada_nega_atuacao_sem_scheduler_e_mostra_alertas(): void
    {
        $this->escalarPadrao();

        // Designação de Lia entregue (capacidade encerrada), sem scheduler/cache.
        $this->dLia->update(['status' => 'entregue', 'encerrada_em' => now()->utc()]);

        $this->actingAs($this->lia)->get('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala')->assertOk()->assertSee('sem cobertura efetiva');

        // Integrante com capacidade encerrada não alterna (403) mesmo dentro da janela.
        $this->actingAs($this->lia)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/alternar', [
            'versao_fala' => 1, 'versao_chat' => 1,
        ])->assertForbidden();
        try {
            app(GerirEscala::class)->alternar($this->ocorrencia->id, 1, 1, null, $this->lia);
            $this->fail('Capacidade encerrada deveria negar alternância.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Histórico preservado e gestor ainda pode substituir a vaga com nova designação vigente.
        $this->assertSame(2, EscalaReuniao::query()->count());
        $this->actingAs($this->gestor)->post('/admin/ocorrencias/'.$this->ocorrencia->id.'/escala/substituir', [
            'funcao' => 'fala', 'designacao_servico_id' => $this->dBia->id, 'aptidao_ref' => 'APT-BIA-01', 'versao' => 1, 'motivo' => 'Cobertura após encerramento',
        ])->assertRedirect(route('admin.escalas.show', $this->ocorrencia));
        $this->assertSame($this->dBia->pessoa_id, EscalaReuniao::query()->where('funcao', 'fala')->whereNull('substituida_em')->firstOrFail()->pessoa_id);
    }

    public function test_falha_de_trilha_reverte_e_autoridade_revogada_bloqueia(): void
    {
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'escala_reuniao.criada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(GerirEscala::class)->escalar($this->ocorrencia->id, $this->dLia->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Falha de trilha deveria reverter a escala inteira.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, EscalaReuniao::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        // Revoga autoridade do gestor (designação CG entregue) e tenta escalar.
        $dGestor = DesignacaoServico::query()->where('pessoa_id', $this->gestor->pessoa_id)->firstOrFail();
        $dGestor->update(['status' => 'entregue']);
        try {
            app(GerirEscala::class)->escalar($this->ocorrencia->id, $this->dLia->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor->fresh());
            $this->fail('Autoridade revogada deveria negar.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, EscalaReuniao::query()->count());
    }
}
