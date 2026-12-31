<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Reunioes\ManterAgenda;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\HorarioReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Reuniao;
use App\Models\TipoReuniao;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgendaTest extends TestCase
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
        $pessoa = $this->pessoa('Gestor Agenda');
        $u = $this->conta($pessoa, 'gestor-agenda-'.Str::random(4).'@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => '2026-12-01T03:00:00+00:00',
            'termino' => '2027-02-01T03:00:00+00:00',
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $u;
    }

    private function equipe(): array
    {
        $gestor = $this->gestor();
        $comum = $this->conta($this->pessoa('Pessoa Comum Agenda'), 'comum-agenda@example.invalid');
        $servico = app(ManterAgenda::class);
        $tipo = $servico->criarTipo('Reunião diária', 'online', 'fechada', $gestor);
        $reuniao = $servico->criarReuniao('Grupo QuarenteNA', $tipo->id, [
            'zoom_url_publica' => 'https://zoom.us/j/603887055',
            'zoom_id_publico' => '603887055',
            'orientacao_publica' => 'Sala online do grupo',
        ], $gestor);

        return [$gestor, $comum, $servico, $tipo, $reuniao];
    }

    public function test_acesso_negado_e_link_no_painel_conforme_capacidade(): void
    {
        [$gestor, $comum, $servico, $tipo, $reuniao] = $this->equipe();

        $this->get('/admin/agenda')->assertRedirect(route('entrar.form'));
        $this->actingAs($comum)->get('/admin/agenda')->assertForbidden();
        $this->actingAs($comum)->post('/admin/agenda/tipos', [
            'nome' => 'X', 'formato' => 'online', 'elegibilidade' => 'aberta',
        ])->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'agenda.acesso.negado', 'usuario_id' => $comum->id]);
        $this->actingAs($gestor)->get('/admin')->assertOk()->assertSee('Agenda');
        $this->actingAs($comum)->get('/admin')->assertOk()->assertDontSee('Agenda</a>');

        $this->actingAs($gestor)->get('/admin/agenda')->assertOk()
            ->assertSee('Reunião diária')->assertSee('Grupo QuarenteNA')->assertSee('603887055');
    }

    public function test_fluxo_completo_reuniao_diaria_20h_22h_e_multiplos_horarios(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/agenda/tipos', [
            'nome' => 'Reunião diária', 'formato' => 'online', 'elegibilidade' => 'fechada',
        ])->assertRedirect(route('admin.agenda.index'));
        $tipo = TipoReuniao::query()->firstOrFail();
        $this->assertSame(1, $tipo->versao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'tipo_reuniao.criado']);

        $this->actingAs($gestor)->post('/admin/agenda/reunioes', [
            'nome' => 'Grupo QuarenteNA', 'tipo_padrao_id' => $tipo->id,
            'zoom_url_publica' => 'https://us02web.zoom.us/j/91640588499',
            'zoom_id_publico' => '91640588499', 'orientacao_publica' => 'Aberta para quem deseja parar',
        ])->assertRedirect(route('admin.agenda.index'));
        $reuniao = Reuniao::query()->firstOrFail();
        $this->assertDatabaseHas('auditorias', ['acao' => 'reuniao.criada']);

        $encargo = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $designacoesAntes = DesignacaoServico::query()->count();
        foreach (range(1, 7) as $dia) {
            $this->actingAs($gestor)->post('/admin/agenda/horarios', [
                'reuniao_id' => $reuniao->id, 'encargo_id' => $encargo->id, 'dia_semana' => $dia,
                'inicio_local' => '20:00', 'fim_local' => '22:00', 'fuso' => 'America/Bahia',
            ])->assertRedirect(route('admin.agenda.index'));
        }
        // Segundo horário no mesmo dia (múltiplos horários no mesmo dia).
        $this->actingAs($gestor)->post('/admin/agenda/horarios', [
            'reuniao_id' => $reuniao->id, 'encargo_id' => $encargo->id, 'dia_semana' => 4,
            'inicio_local' => '10:00', 'fim_local' => '11:00', 'fuso' => 'America/Bahia',
        ])->assertRedirect();
        $this->assertSame(8, HorarioReuniao::query()->count());
        $this->assertSame($designacoesAntes, DesignacaoServico::query()->count());
        $this->assertSame($encargo->id, HorarioReuniao::query()->firstOrFail()->encargo_id);
        $this->assertDatabaseHas('auditorias', ['acao' => 'horario_reuniao.criado']);

        $servico = app(ManterAgenda::class);
        $diario = HorarioReuniao::query()->where('dia_semana', 4)->where('inicio_local', '20:00:00')->firstOrFail();
        $manha = HorarioReuniao::query()->where('dia_semana', 4)->where('inicio_local', '10:00:00')->firstOrFail();
        // 2027-01-07 é quinta-feira (dia 4).
        $o1 = $servico->obterOuCriarOcorrencia($diario->id, '2027-01-07');
        $o1b = $servico->obterOuCriarOcorrencia($diario->id, '2027-01-07');
        $o2 = $servico->obterOuCriarOcorrencia($manha->id, '2027-01-07');
        $this->assertSame($o1->id, $o1b->id);
        $this->assertNotSame($o1->id, $o2->id);
        $this->assertSame('2027-01-07', $o1->data_local);
        $this->assertSame('America/Bahia', $o1->fuso);
        $this->assertSame('recorrente', $o1->origem);
        $this->assertSame($tipo->id, $o1->tipo_reuniao_id);
        $this->assertSame(1, $o1->tipo_versao);
        $this->assertSame(1, $o1->reuniao_versao);
        // 20h–22h em America/Bahia (UTC-3) → 23:00 UTC do mesmo dia a 01:00 UTC do dia seguinte.
        $this->assertSame('2027-01-07 23:00:00', CarbonImmutable::instance($o1->inicio_utc)->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-08 01:00:00', CarbonImmutable::instance($o1->fim_utc)->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-07 13:00:00', CarbonImmutable::instance($o2->inicio_utc)->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, OcorrenciaReuniao::query()->whereKey($o1->id)->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'ocorrencia_reuniao.gerada', 'entidade_id' => (string) $o1->id]);

        // Virada semanal/UTC: domingo 20h → segunda 01:00 UTC, ID distinto.
        $domingo = HorarioReuniao::query()->where('dia_semana', 7)->firstOrFail();
        $oSun = $servico->obterOuCriarOcorrencia($domingo->id, '2027-01-10');
        $this->assertSame('2027-01-10 23:00:00', CarbonImmutable::instance($oSun->inicio_utc)->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-11 01:00:00', CarbonImmutable::instance($oSun->fim_utc)->utc()->format('Y-m-d H:i:s'));

        // Data com dia da semana errado e formato inválido são recusados.
        try {
            $servico->obterOuCriarOcorrencia($diario->id, '2027-01-08');
            $this->fail('Dia da semana errado deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $servico->obterOuCriarOcorrencia($diario->id, '07/01/2027');
            $this->fail('Formato inválido deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_entradas_invalidas_e_zoom_com_senha_sao_recusados(): void
    {
        [$gestor, , $servico, $tipo, $reuniao] = $this->equipe();

        foreach ([
            ['formato' => 'holograma', 'elegibilidade' => 'aberta', 'nome' => 'X'],
            ['formato' => 'online', 'elegibilidade' => 'secreta', 'nome' => 'X'],
            ['formato' => 'online', 'elegibilidade' => 'aberta', 'nome' => ''],
        ] as $invalido) {
            $this->actingAs($gestor)->post('/admin/agenda/tipos', $invalido)->assertSessionHasErrors();
        }

        foreach (['http://zoom.us/j/1', 'https://evil.example/j/1', 'https://user@zoom.us/j/1', 'https://zoom.us/j/1?pwd=abc123', 'https://zoom.us/j/1?passcode=999', 'https://zoom.us:8443/j/1'] as $url) {
            $this->actingAs($gestor)->post('/admin/agenda/reunioes', [
                'nome' => 'Reunião inválida', 'tipo_padrao_id' => $tipo->id, 'zoom_url_publica' => $url,
            ])->assertSessionHasErrors('agenda');
        }
        $this->assertSame(1, Reuniao::query()->count());

        $encargo = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        foreach ([
            ['dia_semana' => 0, 'inicio_local' => '20:00', 'fim_local' => '22:00', 'fuso' => 'America/Bahia', 'encargo_id' => $encargo->id],
            ['dia_semana' => 8, 'inicio_local' => '20:00', 'fim_local' => '22:00', 'fuso' => 'America/Bahia', 'encargo_id' => $encargo->id],
            ['dia_semana' => 1, 'inicio_local' => '22:00', 'fim_local' => '20:00', 'fuso' => 'America/Bahia', 'encargo_id' => $encargo->id],
            ['dia_semana' => 1, 'inicio_local' => '20:00', 'fim_local' => '20:00', 'fuso' => 'America/Bahia', 'encargo_id' => $encargo->id],
            ['dia_semana' => 1, 'inicio_local' => '25:00', 'fim_local' => '26:00', 'fuso' => 'America/Bahia', 'encargo_id' => $encargo->id],
            ['dia_semana' => 1, 'inicio_local' => '20:00', 'fim_local' => '22:00', 'fuso' => 'Marte/Olympus', 'encargo_id' => $encargo->id],
            ['dia_semana' => 1, 'inicio_local' => '20:00', 'fim_local' => '22:00', 'fuso' => 'America/Bahia', 'encargo_id' => 999999],
        ] as $invalido) {
            $this->actingAs($gestor)->post('/admin/agenda/horarios', array_merge(['reuniao_id' => $reuniao->id], $invalido))
                ->assertSessionHasErrors();
        }
        $this->assertSame(0, HorarioReuniao::query()->count());

        // Horário local inexistente/ambíguo (DST) é recusado.
        try {
            $servico->instantesUtc('America/Sao_Paulo', '2018-11-04', '00:30', '01:30');
            $this->fail('Horário inexistente deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $servico->instantesUtc('America/Sao_Paulo', '2019-02-16', '23:30', '23:45');
            $this->fail('Horário ambíguo deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_alteracao_inativacao_e_cancelamento_preservam_historico_e_discriminam_futuras(): void
    {
        [$gestor, , $servico, $tipo, $reuniao] = $this->equipe();
        $encargo = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $horario = $servico->criarHorario($reuniao->id, $encargo->id, 4, '20:00', '22:00', 'America/Bahia', $gestor);

        $passada = $servico->obterOuCriarOcorrencia($horario->id, '2026-01-08');
        $futura = $servico->obterOuCriarOcorrencia($horario->id, '2027-06-03');
        $this->assertSame('ativa', $passada->estado);
        $this->assertSame('ativa', $futura->estado);

        // Versão obsoleta recusa.
        $this->actingAs($gestor)->patch('/admin/agenda/horarios/'.$horario->id, [
            'reuniao_id' => $reuniao->id, 'encargo_id' => $encargo->id, 'dia_semana' => 4,
            'inicio_local' => '21:00', 'fim_local' => '23:00', 'fuso' => 'America/Bahia',
            'ativo' => '1', 'motivo' => 'Ajuste', 'versao' => 99,
        ])->assertSessionHasErrors('agenda');
        $this->assertSame(1, $horario->fresh()->versao);

        $this->actingAs($gestor)->patch('/admin/agenda/horarios/'.$horario->id, [
            'reuniao_id' => $reuniao->id, 'encargo_id' => $encargo->id, 'dia_semana' => 4,
            'inicio_local' => '21:00', 'fim_local' => '23:00', 'fuso' => 'America/Bahia',
            'ativo' => '1', 'motivo' => 'Mudança de horário aprovada', 'versao' => 1,
        ])->assertRedirect(route('admin.agenda.index'));
        $horario->refresh();
        $this->assertSame(2, $horario->versao);
        $this->assertSame('21:00:00', $horario->inicio_local);
        $this->assertDatabaseHas('auditorias', ['acao' => 'horario_reuniao.atualizado', 'entidade_id' => (string) $horario->id]);

        // Passada preservada; futura discriminada (cancelada, mesmo ID, sem reidentificação).
        $this->assertSame('ativa', $passada->fresh()->estado);
        $futura->refresh();
        $this->assertSame('cancelada', $futura->estado);
        $this->assertStringContainsString('Regra alterada', (string) $futura->motivo_cancelamento);
        $this->assertSame(2, $futura->versao);
        // Reconsulta da mesma data devolve a cancelada (não regenera ativa equivalente).
        $reconsulta = $servico->obterOuCriarOcorrencia($horario->id, '2027-06-03');
        $this->assertSame($futura->id, $reconsulta->id);
        $this->assertSame('cancelada', $reconsulta->estado);
        // Nova data segue a regra nova: 21h–23h → 00:00 a 02:00 UTC do dia seguinte.
        $nova = $servico->obterOuCriarOcorrencia($horario->id, '2027-06-10');
        $this->assertNotSame($futura->id, $nova->id);
        $this->assertSame('2027-06-11 00:00:00', CarbonImmutable::instance($nova->inicio_utc)->utc()->format('Y-m-d H:i:s'));

        // Cancelamento via HTTP com versão e motivo; repetição idêntica é idempotente; motivo divergente recusado.
        $this->actingAs($gestor)->post('/admin/agenda/ocorrencias/'.$nova->id.'/cancelar', [
            'motivo' => 'Feriado local', 'versao' => 1,
        ])->assertRedirect(route('admin.agenda.index'));
        $nova->refresh();
        $this->assertSame('cancelada', $nova->estado);
        $this->assertSame('Feriado local', $nova->motivo_cancelamento);
        $this->assertSame(2, $nova->versao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'ocorrencia_reuniao.cancelada', 'entidade_id' => (string) $nova->id]);

        $this->actingAs($gestor)->post('/admin/agenda/ocorrencias/'.$nova->id.'/cancelar', [
            'motivo' => 'Feriado local', 'versao' => 2,
        ])->assertRedirect(route('admin.agenda.index'));
        $this->actingAs($gestor)->post('/admin/agenda/ocorrencias/'.$nova->id.'/cancelar', [
            'motivo' => 'Feriado local', 'versao' => 1,
        ])->assertSessionHasErrors('agenda');
        $this->actingAs($gestor)->post('/admin/agenda/ocorrencias/'.$nova->id.'/cancelar', [
            'motivo' => 'Outro motivo', 'versao' => 2,
        ])->assertSessionHasErrors('agenda');
        $this->assertSame('Feriado local', $nova->fresh()->motivo_cancelamento);

        // Inativação do horário: futura ativa é cancelada e não gera novas.
        $outra = $servico->obterOuCriarOcorrencia($horario->id, '2027-07-01');
        $this->actingAs($gestor)->patch('/admin/agenda/horarios/'.$horario->id, [
            'reuniao_id' => $reuniao->id, 'encargo_id' => $encargo->id, 'dia_semana' => 4,
            'inicio_local' => '21:00', 'fim_local' => '23:00', 'fuso' => 'America/Bahia',
            'motivo' => 'Pausa temporária', 'versao' => 2,
        ])->assertRedirect(route('admin.agenda.index'));
        $this->assertFalse($horario->fresh()->ativo);
        $outra->refresh();
        $this->assertSame('cancelada', $outra->estado);
        $this->assertStringContainsString('inativado', (string) $outra->motivo_cancelamento);
        try {
            $servico->obterOuCriarOcorrencia($horario->id, '2027-07-08');
            $this->fail('Horário inativado não deveria gerar ocorrência.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        // Tipo/reunião também têm versão e histórico.
        $this->actingAs($gestor)->patch('/admin/agenda/tipos/'.$tipo->id, [
            'nome' => 'Reunião diária', 'formato' => 'hibrida', 'elegibilidade' => 'fechada',
            'ativo' => '1', 'versao' => 1,
        ])->assertRedirect();
        $this->assertSame(2, $tipo->fresh()->versao);
        $this->actingAs($gestor)->patch('/admin/agenda/tipos/'.$tipo->id, [
            'nome' => 'Reunião diária', 'formato' => 'online', 'elegibilidade' => 'fechada',
            'versao' => 1,
        ])->assertSessionHasErrors('agenda');
    }

    public function test_inativacao_de_tipo_e_reuniao_cancela_futuras_e_geracao_exige_vigencia(): void
    {
        [$gestor, , $servico, $tipo, $reuniao] = $this->equipe();
        $encargo = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $horario = $servico->criarHorario($reuniao->id, $encargo->id, 4, '20:00', '22:00', 'America/Bahia', $gestor);
        $futura = $servico->obterOuCriarOcorrencia($horario->id, '2027-06-03');
        $this->assertSame('ativa', $futura->estado);

        // Alteração do tipo cancela futuras afetadas (mesmo ID, motivo e auditoria individual).
        $this->actingAs($gestor)->patch('/admin/agenda/tipos/'.$tipo->id, [
            'nome' => 'Reunião diária', 'formato' => 'hibrida', 'elegibilidade' => 'fechada',
            'ativo' => '1', 'versao' => 1,
        ])->assertRedirect(route('admin.agenda.index'));
        $futura->refresh();
        $this->assertSame('cancelada', $futura->estado);
        $this->assertStringContainsString('Tipo alterado', (string) $futura->motivo_cancelamento);
        $this->assertDatabaseHas('auditorias', ['acao' => 'ocorrencia_reuniao.cancelada', 'entidade_id' => (string) $futura->id]);

        $outra = $servico->obterOuCriarOcorrencia($horario->id, '2027-06-10');
        $this->assertSame('ativa', $outra->estado);

        // Inativação da reunião cancela futuras e bloqueia geração.
        $this->actingAs($gestor)->patch('/admin/agenda/reunioes/'.$reuniao->id, [
            'nome' => 'Grupo QuarenteNA', 'tipo_padrao_id' => $tipo->id, 'versao' => 1,
        ])->assertRedirect(route('admin.agenda.index'));
        $outra->refresh();
        $this->assertSame('cancelada', $outra->estado);
        $this->assertStringContainsString('Reunião inativada', (string) $outra->motivo_cancelamento);
        try {
            $servico->obterOuCriarOcorrencia($horario->id, '2027-06-17');
            $this->fail('Reunião inativa não deveria gerar ocorrência.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        // Reativa reunião e inativa o tipo: geração também é bloqueada.
        $this->actingAs($gestor)->patch('/admin/agenda/reunioes/'.$reuniao->id, [
            'nome' => 'Grupo QuarenteNA', 'tipo_padrao_id' => $tipo->id, 'ativo' => '1', 'versao' => 2,
        ])->assertRedirect(route('admin.agenda.index'));
        $this->actingAs($gestor)->patch('/admin/agenda/tipos/'.$tipo->id, [
            'nome' => 'Reunião diária', 'formato' => 'hibrida', 'elegibilidade' => 'fechada',
            'versao' => 2,
        ])->assertRedirect(route('admin.agenda.index'));
        try {
            $servico->obterOuCriarOcorrencia($horario->id, '2027-06-24');
            $this->fail('Tipo inativo não deveria gerar ocorrência.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_falha_de_trilha_reverte_e_autoridade_revalidada(): void
    {
        $gestor = $this->gestor();
        $servico = app(ManterAgenda::class);
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'tipo_reuniao.criado') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(ManterAgenda::class)->criarTipo('Sem trilha', 'online', 'aberta', $gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, TipoReuniao::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        $servico = app(ManterAgenda::class);
        $tipo = $servico->criarTipo('Reunião diária', 'online', 'fechada', $gestor);
        $reuniao = $servico->criarReuniao('Grupo QuarenteNA', $tipo->id, [], $gestor);
        $encargo = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $horario = $servico->criarHorario($reuniao->id, $encargo->id, 4, '20:00', '22:00', 'America/Bahia', $gestor);

        // Falha de trilha na geração de ocorrência reverte a ocorrência.
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'ocorrencia_reuniao.gerada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(ManterAgenda::class)->obterOuCriarOcorrencia($horario->id, '2027-01-07');
            $this->fail('Falha de trilha deveria reverter ocorrência.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, OcorrenciaReuniao::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        // Conflito de versão no serviço.
        try {
            $servico->atualizarTipo($tipo->id, 'Outra', 'online', 'aberta', true, 99, $gestor);
            $this->fail('Conflito esperado.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }

        // Revogada a designação, o serviço nega mutações.
        $d = DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->firstOrFail();
        $d->update(['status' => 'entregue']);
        try {
            $servico->criarTipo('Sem autoridade', 'online', 'aberta', $gestor->fresh());
            $this->fail('Autoridade revogada deveria negar.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, TipoReuniao::query()->count());
    }
}
