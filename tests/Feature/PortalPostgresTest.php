<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ManterConfiguracao;
use App\Funcionalidades\Reunioes\ManterAgenda;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class PortalPostgresTest extends TestCase
{
    use ExigePostgres;

    private Usuario $gestor;

    private string $dataLocal;

    private int $ocorrenciaId;

    private int $reuniaoId;

    private int $tipoId;

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->exigirPostgres()) {
            return;
        }
        $agora = CarbonImmutable::parse('2026-12-31 20:30:00', 'America/Bahia');
        Carbon::setTestNow($agora);
        CarbonImmutable::setTestNow($agora);
        app(CatalogoEncargos::class)->garantir();

        $p = new Pessoa;
        $p->nome_exibicao = 'Gestor Portal PG';
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();
        $this->gestor = Usuario::query()->create([
            'pessoa_id' => $p->id, 'email' => 'gestor-portal-pg@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true,
        ]);
        $this->gestor->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $p->id, 'encargo_id' => $cg->id, 'inicio' => '2026-12-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        $config = app(ManterConfiguracao::class);
        $config->salvar('nome_grupo', 'Grupo QuarenteNA', 0, $this->gestor);

        $rsg = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $agenda = app(ManterAgenda::class);
        $tipo = $agenda->criarTipo('Reunião diária', 'online', 'fechada', $this->gestor);
        $reuniao = $agenda->criarReuniao('Grupo QuarenteNA', $tipo->id, [
            'zoom_url_publica' => 'https://zoom.us/j/603887055',
            'zoom_id_publico' => '603887055',
            'orientacao_publica' => 'Entre com o nome que preferir',
        ], $this->gestor);
        $horario = $agenda->criarHorario($reuniao->id, $rsg->id, $agora->dayOfWeekIso, '20:00', '22:00', 'America/Bahia', $this->gestor);
        $this->dataLocal = $agora->format('Y-m-d');
        $occ = $agenda->obterOuCriarOcorrencia($horario->id, $this->dataLocal);
        $this->ocorrenciaId = $occ->id;
        $this->reuniaoId = $reuniao->id;
        $this->tipoId = $tipo->id;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_html_publico_reflete_edicao_e_cancelamento_sem_cache_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $antes = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('20:00–22:00', $antes);
        $this->assertStringContainsString('https://zoom.us/j/603887055', $antes);
        $this->assertStringContainsString('Horário em andamento', $antes);

        // Edição confirmada da reunião (limpa link público) aparece na próxima resposta, sem cache.
        app(ManterAgenda::class)->atualizarReuniao($this->reuniaoId, 'Grupo QuarenteNA', $this->tipoId, [
            'zoom_url_publica' => null,
            'zoom_id_publico' => '603887055',
            'orientacao_publica' => 'Entre com o nome que preferir',
        ], true, 1, $this->gestor);
        $depoisEdicao = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Link de entrada ainda não publicado.', $depoisEdicao);
        $this->assertStringNotContainsString('https://zoom.us/j/603887055', $depoisEdicao);
        $this->assertStringContainsString('20:00–22:00', $depoisEdicao);

        // Cancelamento confirmado: HTML seguinte não mostra a ocorrência nem afirma sala/reunião.
        app(ManterAgenda::class)->cancelarOcorrencia($this->ocorrenciaId, 'Sala indisponível', 1, $this->gestor);
        $depoisCancelamento = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Nenhuma reunião confirmada nos próximos dias', $depoisCancelamento);
        $this->assertStringNotContainsString('20:00–22:00', $depoisCancelamento);
        $this->assertStringNotContainsString('cancelada', $depoisCancelamento);
        $this->assertStringContainsString('Tentar novamente', $depoisCancelamento);

        // Ocorrência continua persistida (histórico), apenas fora da projeção pública.
        $this->assertSame('cancelada', OcorrenciaReuniao::query()->findOrFail($this->ocorrenciaId)->estado);
    }
}
