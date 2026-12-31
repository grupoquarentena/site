<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ManterConfiguracao;
use App\Funcionalidades\Reunioes\ConsultarAgendaPublica;
use App\Funcionalidades\Reunioes\ManterAgenda;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\GerirEscala;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\EscalaReuniao;
use App\Models\HorarioReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Reuniao;
use App\Models\TipoReuniao;
use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class PortalTest extends TestCase
{
    private Usuario $gestor;

    private Reuniao $reuniao;

    private HorarioReuniao $horarioNoite;

    private OcorrenciaReuniao $occNoite;

    private OcorrenciaReuniao $occManha;

    private string $dataLocal;

    protected function setUp(): void
    {
        parent::setUp();
        $agora = CarbonImmutable::parse('2026-12-31 20:30:00', 'America/Bahia');
        Carbon::setTestNow($agora);
        CarbonImmutable::setTestNow($agora);
        app(CatalogoEncargos::class)->garantir();

        $gp = $this->pessoa('Gestor Portal');
        $this->gestor = $this->conta($gp, 'gestor-portal@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $this->designar($gp, $cg);

        $config = app(ManterConfiguracao::class);
        $config->salvar('nome_grupo', 'Grupo QuarenteNA', 0, $this->gestor);
        $config->salvar('texto_boas_vindas', 'Bem-vindo ao grupo', 0, $this->gestor);
        $config->salvar('conteudo_na', 'NA é uma irmandade de apoio gratuito.', 0, $this->gestor);
        $config->salvar('historia', 'História pública do grupo.', 0, $this->gestor);
        $config->salvar('contato_institucional', 'contato@grupoquarentena.example', 0, $this->gestor);
        $config->salvarReferencia('Reuniões virtuais NA', 'https://na.org.br/virtual', 'publica', $this->gestor);
        $config->salvarReferencia('Documento interno', 'https://na.org.br/internal', 'restrita', $this->gestor);

        $rsg = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $pLia = $this->pessoa('Lia Dupla');
        $pRui = $this->pessoa('Rui Dupla');
        $uLia = $this->conta($pLia, 'lia@example.invalid');
        $uRui = $this->conta($pRui, 'rui@example.invalid');
        $dLia = $this->designar($pLia, $rsg);
        $dRui = $this->designar($pRui, $rsg);

        $agenda = app(ManterAgenda::class);
        $tipo = $agenda->criarTipo('Reunião diária', 'online', 'fechada', $this->gestor);
        $this->reuniao = $agenda->criarReuniao('Grupo QuarenteNA', $tipo->id, [
            'zoom_url_publica' => 'https://zoom.us/j/603887055',
            'zoom_id_publico' => '603887055',
            'orientacao_publica' => 'Entre com o nome que preferir',
        ], $this->gestor);
        $dia = $agora->dayOfWeekIso;
        $this->dataLocal = $agora->format('Y-m-d');
        $this->horarioNoite = $agenda->criarHorario($this->reuniao->id, $rsg->id, $dia, '20:00', '22:00', 'America/Bahia', $this->gestor);
        $horarioManha = $agenda->criarHorario($this->reuniao->id, $rsg->id, $dia, '10:00', '11:00', 'America/Bahia', $this->gestor);
        $this->occNoite = $agenda->obterOuCriarOcorrencia($this->horarioNoite->id, $this->dataLocal);
        $this->occManha = $agenda->obterOuCriarOcorrencia($horarioManha->id, $this->dataLocal);

        // Escala não pode aparecer em nenhuma resposta pública.
        app(GerirEscala::class)->escalar($this->occNoite->id, $dLia->id, $dRui->id, 'APT-LIA-01', 'APT-RUI-01', 'Escala da semana', $this->gestor);
        $this->assertNotNull($uLia->id);
        $this->assertNotNull($uRui->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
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
            'pessoa_id' => $pessoa->id, 'email' => $email, 'password' => 'uma-senha-segura', 'ativo' => true,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    private function designar(Pessoa $pessoa, Encargo $encargo): DesignacaoServico
    {
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id, 'encargo_id' => $encargo->id,
            'inicio' => '2026-12-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $d->refresh();
    }

    public function test_landing_ssr_sem_login_sem_js_com_agenda_cta_e_privacidade(): void
    {
        $resposta = $this->get('/');
        $resposta->assertOk()
            ->assertSee('Agenda confirmada')
            ->assertSee('Horário em andamento')
            ->assertSee('20:00–22:00')
            ->assertSee('10:00–11:00')
            ->assertSee('America/Bahia')
            ->assertSee('Reunião diária')
            ->assertSee('fechada')
            ->assertSee('online')
            ->assertSee('Entrar na reunião (Zoom)')
            ->assertSee('https://zoom.us/j/603887055')
            ->assertSee('ID público da reunião: 603887055')
            ->assertSee('Entre com o nome que preferir')
            ->assertSee('O horário previsto não comprova que a sala Zoom está aberta.')
            ->assertSee('Sobre o NA')
            ->assertSee('História do grupo')
            ->assertSee('Apoio')
            ->assertSee('Privacidade')
            ->assertSee('Reuniões virtuais NA')
            ->assertSee('https://na.org.br/virtual')
            ->assertSee('área administrativa')
            ->assertSee('/admin')
            ->assertDontSee('Documento interno')
            ->assertDontSee('https://na.org.br/internal')
            ->assertDontSee('Lia Dupla')
            ->assertDontSee('Rui Dupla')
            ->assertDontSee('lia@example.invalid')
            ->assertDontSee('APT-LIA-01')
            ->assertDontSee('cancelada')
            ->assertDontSee('<script', false);

        $html = (string) $resposta->getContent();
        $this->assertSame(1, substr_count($html, 'class="botao-cta"'));
        // Duas ocorrências distintas no mesmo dia: a de 20h é o contexto em andamento, não a de 10h (já encerrada).
        $this->assertStringContainsString('20:00–22:00', $html);
        $this->assertStringContainsString('10:00–11:00', $html);

        // Consulta repetida não duplica ocorrências (sem cache/regeneração).
        $antes = OcorrenciaReuniao::query()->count();
        $this->get('/')->assertOk();
        $this->assertSame($antes, OcorrenciaReuniao::query()->count());
        $this->assertSame(2, OcorrenciaReuniao::query()->where('data_local', $this->dataLocal)->count());
        $this->assertNotSame($this->occNoite->id, $this->occManha->id);
    }

    public function test_link_revogado_e_cancelamento_aparecem_na_proxima_resposta_sem_cache(): void
    {
        $agenda = app(ManterAgenda::class);
        // Revoga o link público (limpa URL) mantendo ID/orientação.
        $agenda->atualizarReuniao($this->reuniao->id, 'Grupo QuarenteNA', $this->reuniao->tipo_padrao_id, [
            'zoom_url_publica' => null,
            'zoom_id_publico' => '603887055',
            'orientacao_publica' => 'Entre com o nome que preferir',
        ], true, 1, $this->gestor);

        $this->get('/')->assertOk()
            ->assertSee('Link de entrada ainda não publicado.')
            ->assertSee('ID público da reunião: 603887055')
            ->assertDontSee('Entrar na reunião (Zoom)')
            ->assertDontSee('https://zoom.us/j/603887055');

        // Cancela a ocorrência em andamento: some da próxima renderização e cai no fallback sem inventar reunião.
        $agenda->cancelarOcorrencia($this->occNoite->id, 'Sala indisponível', 1, $this->gestor);
        $this->get('/')->assertOk()
            ->assertSee('Nenhuma reunião confirmada nos próximos dias')
            ->assertSee('Tentar novamente')
            ->assertDontSee('20:00–22:00')
            ->assertDontSee('cancelada')
            ->assertDontSee('Sala indisponível')
            ->assertDontSee('Entrar na reunião (Zoom)');
    }

    public function test_agenda_vazia_e_conteudo_local_seguro(): void
    {
        EscalaReuniao::query()->delete();
        OcorrenciaReuniao::query()->delete();
        HorarioReuniao::query()->delete();
        Reuniao::query()->delete();
        TipoReuniao::query()->delete();

        $this->get('/')->assertOk()
            ->assertSee('Nenhuma reunião confirmada nos próximos dias')
            ->assertSee('Agenda semanal vazia')
            ->assertSee('Bem-vindo ao grupo')
            ->assertSee('NA é uma irmandade de apoio gratuito.')
            ->assertSee('História pública do grupo.')
            ->assertDontSee('contato@grupoquarentena.example')
            ->assertDontSee('Entrar na reunião (Zoom)');
    }

    public function test_erro_de_leitura_e_indisponibilidade_sem_afirmar_agenda_vazia(): void
    {
        $this->app->bind(ConsultarAgendaPublica::class, fn () => new class extends ConsultarAgendaPublica
        {
            public function __construct() {}

            public function consultar(): array
            {
                throw new \RuntimeException('falha simulada de banco');
            }
        });

        $resposta = $this->get('/')->assertOk()
            ->assertSee('Agenda temporariamente indisponível')
            ->assertSee('Tentar novamente')
            ->assertDontSee('Nenhuma reunião confirmada')
            ->assertDontSee('falha simulada')
            ->assertDontSee('SQLSTATE');
        $html = (string) $resposta->getContent();
        $this->assertStringNotContainsString('Exception', $html);
    }

    public function test_acesso_administrativo_exige_login_e_segue_funcionando(): void
    {
        $this->get('/admin')->assertRedirect(route('entrar.form'));
        $this->actingAs($this->gestor)->get('/admin')->assertOk()->assertSee('Agenda');
        $this->post('/sair');
        $this->get('/entrar')->assertOk();
    }
}
