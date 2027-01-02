<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\EnviarMensagem;
use App\Funcionalidades\Comunicacao\ProgramarDivulgacao;
use App\Funcionalidades\Comunicacao\VersionarModelo;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\Auditoria;
use App\Models\CredencialIntegracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\ExecucaoRotina;
use App\Models\HorarioReuniao;
use App\Models\Integracao;
use App\Models\MensagemSaida;
use App\Models\ModeloMensagem;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Reuniao;
use App\Models\TipoReuniao;
use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class DivulgacaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        config(['comunicacao.integracoes.hosts_permitidos' => ['integracoes.example.com'], 'comunicacao.mensagens.rate_limit_por_minuto' => 100, 'comunicacao.mensagens.circuit_breaker_falhas' => 100]);
        $this->app->instance(ResolverEnderecos::class, new class extends ResolverEnderecos
        {
            /** @return list<string> */
            public function resolver(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    private function agora(string $utc): void
    {
        $c = CarbonImmutable::parse($utc, 'UTC');
        CarbonImmutable::setTestNow($c);
        Carbon::setTestNow($c);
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
        $p = $this->pessoa('Gestor Divulgação');
        $u = $this->conta($p);
        $e = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create(['pessoa_id' => $p->id, 'encargo_id' => $e->id, 'inicio' => now()->subDay(), 'termino' => now()->addDays(90), 'status' => 'ativo']);

        return $u;
    }

    private function criarModeloDivulgacao(Usuario $gestor): void
    {
        $s = app(VersionarModelo::class);
        $s->salvar('divulgacao_reuniao', 'Divulgação de reunião', 'mensagem', 'Reunião: {{ prazo }} ({{ protocolo }}).', 0, $gestor);
        $m = ModeloMensagem::query()->where('chave', 'divulgacao_reuniao')->firstOrFail();
        $p = $s->registrarPrevia($m->id, 1, $gestor);
        $s->aprovar($m->id, 1, 1, $gestor, (int) $p->getKey());
    }

    private function ocorrencia(string $inicioLocal = '2027-01-02 19:00:00', string $dataLocal = '2027-01-02'): OcorrenciaReuniao
    {
        $enc = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        $tipo = TipoReuniao::query()->firstOrCreate(['nome' => 'Estudo'], ['formato' => 'online', 'elegibilidade' => 'aberta', 'ativo' => true, 'versao' => 1]);
        $reuniao = Reuniao::query()->firstOrCreate(['nome' => 'Reunião'], ['tipo_padrao_id' => $tipo->id, 'ativo' => true, 'zoom_url_publica' => 'https://zoom.example.invalid/j/segredo', 'versao' => 1]);
        $inicio = CarbonImmutable::parse($inicioLocal, 'America/Bahia')->utc();

        return OcorrenciaReuniao::query()->create([
            'horario_reuniao_id' => $this->horario($reuniao, $enc, substr($inicioLocal, 11))->id,
            'reuniao_id' => $reuniao->id,
            'tipo_reuniao_id' => $tipo->id,
            'origem' => 'recorrente',
            'data_local' => $dataLocal,
            'fuso' => 'America/Bahia',
            'inicio_utc' => $inicio,
            'fim_utc' => $inicio->addHour(),
            'estado' => 'ativa',
            'versao' => 1,
            'tipo_versao' => 1,
            'reuniao_versao' => 1,
        ]);
    }

    private function horario(Reuniao $reuniao, Encargo $enc, string $inicio = '19:00:00'): HorarioReuniao
    {
        $fim = CarbonImmutable::parse($inicio, 'UTC')->addHour()->format('H:i:s');

        return HorarioReuniao::query()->firstOrCreate(
            ['reuniao_id' => $reuniao->id, 'dia_semana' => 1, 'inicio_local' => $inicio],
            ['encargo_id' => $enc->id, 'fim_local' => $fim, 'fuso' => 'America/Bahia', 'ativo' => true, 'versao' => 1]
        );
    }

    private function prepararEnvio(Usuario $gestor): void
    {
        $i = Integracao::query()->create(['chave' => 'evolution', 'nome' => 'Evolution', 'endpoint' => 'https://integracoes.example.com/api', 'versao_api' => 'v2', 'ativo' => true, 'editavel_por' => 'CG,SG', 'escopo' => 'comunicacao', 'revisao' => 2]);
        CredencialIntegracao::query()->create(['integracao_id' => $i->id, 'provedor' => 'evolution', 'segredo_ref' => 'db', 'segredo_cifrado' => 'segredo-super-secreto-123', 'rotacionado_em' => now()->utc(), 'versao' => 1, 'confirmada_em' => now()->utc(), 'endpoint_confirmado' => 'https://integracoes.example.com/api']);
        app(EnviarMensagem::class)->definirHabilitada(true, $gestor);
    }

    private function configurarTudo(Usuario $gestor): int
    {
        $this->criarModeloDivulgacao($gestor);
        $grupo = app(EnviarMensagem::class)->autorizarGrupo('Grupo Serviço', '120363000000000030@g.us', 'servico', $gestor);
        $s = app(ProgramarDivulgacao::class);
        app(EnviarMensagem::class)->definirHabilitada(true, $gestor);
        $r = $s->configurarAntecedencia(15, 0, $gestor);
        $r = $s->configurarDestino($grupo->id, $r->versao, $gestor);
        $r = $s->configurarModelo('divulgacao_reuniao', $r->versao, $gestor);
        $s->habilitar(true, $r->versao, $gestor);

        return $grupo->id;
    }

    public function test_policy_duas_ocorrencias_disparos_independentes_e_idempotencia(): void
    {
        $gestor = $this->gestor();
        $this->get('/admin/divulgacoes')->assertRedirect(route('entrar.form'));
        $comum = $this->conta($this->pessoa('Comum'));
        $this->actingAs($comum)->get('/admin/divulgacoes')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'divulgacao.acesso.negado', 'usuario_id' => $comum->id]);

        $this->configurarTudo($gestor);
        $o1 = $this->ocorrencia('2027-01-02 00:05:00');
        $o2 = $this->ocorrencia('2027-01-02 19:00:00');
        $s = app(ProgramarDivulgacao::class);
        $this->agora('2027-01-02 02:50:30'); // 23:50 de 01/01 em America/Bahia, 15 min antes de 00:05 local
        $r1 = $s->executar('teste');
        $this->assertSame(1, $r1['criadas']);
        $msg1 = MensagemSaida::query()->where('origem', 'rotina')->firstOrFail();
        $this->assertStringContainsString('divulgacao:'.$o1->id.':v1', $msg1->chave_idempotencia);
        $this->assertSame(0, $s->executar('teste')['criadas']);

        $this->agora('2027-01-02 21:45:00'); // 18:45 local, 15 min antes de 19:00
        $this->assertSame(1, $s->executar('teste')['criadas']);
        $msg2 = MensagemSaida::query()->where('origem', 'rotina')->orderByDesc('id')->firstOrFail();
        $this->assertStringContainsString('divulgacao:'.$o2->id.':v1', $msg2->chave_idempotencia);
        $this->assertSame(2, MensagemSaida::query()->where('origem', 'rotina')->count());
        Queue::assertPushed(EnviarMensagemJob::class, 2);
        $audit = (string) json_encode(Auditoria::query()->where('acao', 'divulgacao.programada')->get()->toArray());
        $this->assertStringNotContainsString('zoom.example.invalid', $audit);
        $this->assertSame(0, ExecucaoRotina::query()->where('status', 'em_execucao')->count());
        $this->actingAs($gestor)->get('/admin/divulgacoes')->assertOk()->assertSee('Antecedência: 15 min');
    }

    public function test_cancelamento_edicao_e_rotina_desligada_suspendem_e_envio_renderiza_sem_zoom(): void
    {
        $gestor = $this->gestor();
        $this->prepararEnvio($gestor);
        $this->configurarTudo($gestor);
        $oco = $this->ocorrencia('2027-01-02 19:00:00');
        $oco2 = $this->ocorrencia('2027-01-03 19:00:00', '2027-01-03');
        $s = app(ProgramarDivulgacao::class);
        $this->agora('2027-01-02 21:45:00');
        $s->executar('teste');
        $msg = MensagemSaida::query()->orderBy('id')->firstOrFail();
        Http::fake(['https://integracoes.example.com/api/message/sendText/quarentena' => Http::response(['key' => ['id' => 'ext-div']], 200, ['Content-Type' => 'application/json'])]);
        app(EnviarMensagem::class)->processarMensagem($msg->id, 'teste');
        $this->assertSame('aceito_tecnico', $msg->fresh()->status, (string) $msg->fresh()->erro_redigido);
        Http::assertSent(fn ($request): bool => is_string($request['text']) && str_contains($request['text'], 'Reunião: 02/01/2027 19:00') && str_contains($request['text'], 'REU-'.$oco->id) && ! str_contains($request['text'], 'zoom.example.invalid'));
        $this->assertSame('ativa', $oco->fresh()->estado);

        // Cancelamento após reserva (mensagem pendente) suspende sem alterar agenda.
        $this->agora('2027-01-03 21:45:00'); // 18:45 local do dia 03
        $s->executar('teste');
        $pendente = MensagemSaida::query()->where('id', '!=', $msg->id)->orderByDesc('id')->firstOrFail();
        $oco2->update(['estado' => 'cancelada', 'motivo_cancelamento' => 'Sem quórum']);
        app(EnviarMensagem::class)->processarMensagem($pendente->id, 'teste');
        $this->assertSame('suspenso', $pendente->fresh()->status);
        $this->assertSame('cancelada', $oco2->fresh()->estado);

        // Mudança de versão/início invalida aviso de ocorrência ativa.
        $this->agora('2027-01-04 21:45:00');
        $oco3 = $this->ocorrencia('2027-01-04 19:00:00', '2027-01-04');
        $s->executar('teste');
        $msg3 = MensagemSaida::query()->where('chave_idempotencia', 'like', '%divulgacao:'.$oco3->id.':v1%')->firstOrFail();
        $oco3->update(['versao' => 2]);
        app(EnviarMensagem::class)->processarMensagem($msg3->id, 'teste');
        $this->assertSame('suspenso', $msg3->fresh()->status);

        // Falha de trilha na programação reverte e registra execução falha.
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'divulgacao.programada') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        $this->agora('2027-01-05 21:45:00');
        $this->ocorrencia('2027-01-05 19:00:00', '2027-01-05');
        $antes = MensagemSaida::query()->count();
        try {
            app(ProgramarDivulgacao::class)->executar('teste');
            $this->fail('Trilha falha deve reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($antes, MensagemSaida::query()->count());
        $this->assertDatabaseHas('execucoes_rotinas', ['rotina_chave' => 'divulgacoes_reuniao', 'status' => 'falha']);
    }

    public function test_gate_desligado_bloqueia_habilitacao_e_leitura_com_falha_de_trilha_nega(): void
    {
        $gestor = $this->gestor();
        $this->criarModeloDivulgacao($gestor);
        $grupo = app(EnviarMensagem::class)->autorizarGrupo('Grupo Serviço', '120363000000000040@g.us', 'servico', $gestor);
        $s = app(ProgramarDivulgacao::class);
        $r = $s->configurarAntecedencia(15, 0, $gestor);
        $r = $s->configurarDestino($grupo->id, $r->versao, $gestor);
        $r = $s->configurarModelo('divulgacao_reuniao', $r->versao, $gestor);
        $this->actingAs($gestor)->post('/admin/divulgacoes/habilitar', ['versao_esperada' => $r->versao])->assertSessionHasErrors('habilitar');
        $this->assertFalse($s->rotina()->ativo);

        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'divulgacao.listada') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        $this->actingAs($gestor)->get('/admin/divulgacoes')->assertStatus(503);
    }
}
