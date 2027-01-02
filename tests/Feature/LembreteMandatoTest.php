<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\EnviarMensagem;
use App\Funcionalidades\Comunicacao\ProgramarLembretes;
use App\Funcionalidades\Comunicacao\VersionarModelo;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\Auditoria;
use App\Models\CredencialIntegracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Integracao;
use App\Models\MensagemSaida;
use App\Models\ModeloMensagem;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class LembreteMandatoTest extends TestCase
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

    private function pessoa(string $nome, ?string $telefone = null): Pessoa
    {
        $p = new Pessoa;
        $p->nome_exibicao = $nome;
        $p->ativo = true;
        $p->revisao = 1;
        if ($telefone !== null) {
            $p->setAttribute('telefone_cipher', $telefone);
        }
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
        $p = $this->pessoa('Gestor Lembretes');
        $u = $this->conta($p);
        $e = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create(['pessoa_id' => $p->id, 'encargo_id' => $e->id, 'inicio' => now()->subDay(), 'termino' => now()->addDays(90), 'status' => 'ativo']);

        return $u;
    }

    private function designacao(Pessoa $pessoa, string $status = 'ativo', ?string $termo = '2027-01-08 23:59:59', ?string $encerrada = null): DesignacaoServico
    {
        $e = Encargo::query()->firstOrCreate(['codigo' => 'MESA'], ['nome' => 'Mesa', 'tipo' => 'mesa', 'ativo' => true]);

        return DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id, 'encargo_id' => $e->id,
            'inicio' => CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
            'termino' => $termo !== null ? CarbonImmutable::parse($termo, 'UTC') : null,
            'status' => $status, 'encerrada_em' => $encerrada !== null ? CarbonImmutable::parse($encerrada, 'UTC') : null,
        ]);
    }

    private function prepararEnvio(Usuario $gestor): void
    {
        $i = Integracao::query()->create(['chave' => 'evolution', 'nome' => 'Evolution', 'endpoint' => 'https://integracoes.example.com/api', 'versao_api' => 'v2', 'ativo' => true, 'editavel_por' => 'CG,SG', 'escopo' => 'comunicacao', 'revisao' => 2]);
        CredencialIntegracao::query()->create(['integracao_id' => $i->id, 'provedor' => 'evolution', 'segredo_ref' => 'db', 'segredo_cifrado' => 'segredo-super-secreto-123', 'rotacionado_em' => now()->utc(), 'versao' => 1, 'confirmada_em' => now()->utc(), 'endpoint_confirmado' => 'https://integracoes.example.com/api']);
        app(EnviarMensagem::class)->definirHabilitada(true, $gestor);
    }

    private function criarModeloLembrete(Usuario $gestor): void
    {
        $s = app(VersionarModelo::class);
        $s->salvar('lembrete_mandato', 'Lembrete de mandato', 'mensagem', 'Lembrete institucional: prazo {{ prazo }}, protocolo {{ protocolo }}.', 0, $gestor);
        $m = ModeloMensagem::query()->where('chave', 'lembrete_mandato')->firstOrFail();
        $p = $s->registrarPrevia($m->id, 1, $gestor);
        $s->aprovar($m->id, 1, 1, $gestor, (int) $p->getKey());
    }

    public function test_policy_configuracao_e_marcos_idempotentes_com_contato_e_grupo(): void
    {
        $gestor = $this->gestor();
        $this->get('/admin/lembretes')->assertRedirect(route('entrar.form'));
        $comum = $this->conta($this->pessoa('Comum'));
        $this->actingAs($comum)->get('/admin/lembretes')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'lembrete.acesso.negado', 'usuario_id' => $comum->id]);

        $grupo = app(EnviarMensagem::class)->autorizarGrupo('Grupo Serviço', '120363000000000020@g.us', 'servico', $gestor);
        $titular = $this->pessoa('Titular Lembrete', '5571999999999');
        $designacao = $this->designacao($titular);
        $servico = app(ProgramarLembretes::class);
        $this->criarModeloLembrete($gestor);
        $servico->registrarConsentimento($titular->id, true, $this->conta($titular));
        $this->actingAs($gestor)->post('/admin/lembretes/configurar', ['marcos' => '30,7,1', 'grupo_id' => $grupo->id, 'contato_operacional' => '1', 'contato_autorizado' => '1', 'modelo_chave' => 'lembrete_mandato', 'versao_esperada' => 0])
            ->assertRedirect();
        $this->assertDatabaseHas('auditorias', ['acao' => 'lembrete.configurado']);
        $r = $servico->rotina();
        $this->assertFalse($r->ativo);
        $this->actingAs($gestor)->post('/admin/lembretes/habilitar', ['versao_esperada' => $r->versao])->assertRedirect();
        $rel = $servico->executar('teste');
        $this->assertSame(2, $rel['criadas']);
        $msgs = MensagemSaida::query()->where('origem', 'rotina')->get();
        $this->assertCount(2, $msgs);
        $this->assertTrue($msgs->contains(fn (MensagemSaida $m): bool => $m->grupo_id !== null));
        $this->assertTrue($msgs->contains(fn (MensagemSaida $m): bool => $m->grupo_id === null));
        Queue::assertPushed(EnviarMensagemJob::class, 2);
        $audit = (string) json_encode(Auditoria::query()->whereIn('acao', ['lembrete.programado', 'lembrete.execucao'])->get()->toArray());
        $this->assertStringNotContainsString('5571999999999', $audit);
        $this->assertStringNotContainsString('Titular Lembrete', $audit);
        $this->assertSame(0, $servico->executar('teste')['criadas']);
        $this->assertSame('ativo', $designacao->fresh()->status);
        $this->assertSame(0, DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->where('status', 'entregue')->count());
        $this->actingAs($gestor)->get('/admin/lembretes')->assertOk()->assertDontSee('5571999999999')->assertSee('Marcos: 30, 7, 1 dias');
    }

    public function test_contato_ausente_gera_pendencia_explicita_e_conclusao_unica(): void
    {
        $gestor = $this->gestor();
        $servico = app(ProgramarLembretes::class);
        $this->criarModeloLembrete($gestor);
        $semContato = $this->pessoa('Sem Contato');
        $this->designacao($semContato);
        $servico->configurar([7], null, true, true, 'lembrete_mandato', 0, $gestor);
        $servico->habilitar(true, 1, $gestor);
        $r = $servico->executar('teste');
        $this->assertSame(0, $r['criadas']);
        $this->assertSame(1, $r['pendencias']);
        $msg = MensagemSaida::query()->where('origem', 'rotina')->firstOrFail();
        $this->assertSame('suspenso', $msg->status);
        $this->assertStringContainsString('pendência explícita', (string) $msg->erro_redigido);
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('auditorias', ['acao' => 'lembrete.pendencia_contato']);

        $concluida = $this->pessoa('Concluída', '5571988887777');
        $servico->registrarConsentimento($concluida->id, true, $this->conta($concluida));
        $this->designacao($concluida, 'concluido', '2027-01-05 12:00:00', '2027-01-01 15:00:00');
        $servico->configurar([7], null, true, true, 'lembrete_mandato', 2, $gestor);
        $servico->habilitar(true, 3, $gestor);
        $r2 = $servico->executar('teste');
        $conclusao = MensagemSaida::query()->where('chave_idempotencia', 'like', '%:conclusao:privado')->get();
        $this->assertCount(1, $conclusao);
        $this->assertSame(1, $r2['criadas']);
        $this->assertSame(0, $servico->executar('teste')['criadas']);
    }

    public function test_revalidacao_suspende_apos_entrega_desabilitacao_e_falha_de_trilha_reverte(): void
    {
        $gestor = $this->gestor();
        $this->prepararEnvio($gestor);
        $titular = $this->pessoa('Titular Revalidado', '5571966665555');
        $designacao = $this->designacao($titular);
        $servico = app(ProgramarLembretes::class);
        $this->criarModeloLembrete($gestor);
        $servico->registrarConsentimento($titular->id, true, $this->conta($titular));
        $servico->configurar([7], null, true, true, 'lembrete_mandato', 0, $gestor);
        $servico->habilitar(true, 1, $gestor);
        $servico->executar('teste');
        $msg = MensagemSaida::query()->where('origem', 'rotina')->firstOrFail();
        Http::fake(['https://integracoes.example.com/api/message/sendText/quarentena' => Http::response(['key' => ['id' => 'ext-lembrete']], 200, ['Content-Type' => 'application/json'])]);
        app(EnviarMensagem::class)->processarMensagem($msg->id, 'teste');
        $this->assertSame('aceito_tecnico', $msg->fresh()->status);
        Http::assertSent(fn ($request): bool => is_string($request['text']) && str_contains($request['text'], 'Lembrete institucional: prazo 08/01/2027') && ! str_contains($request['text'], '5571966665555'));

        $segundaPessoa = $this->pessoa('Segunda Titular', '5571944443333');
        $segunda = $this->designacao($segundaPessoa);
        $servico->registrarConsentimento($segundaPessoa->id, true, $this->conta($segundaPessoa));
        $servico->executar('teste');
        $msg2 = MensagemSaida::query()->where('origem', 'rotina')->orderByDesc('id')->firstOrFail();
        $segunda->update(['status' => 'entregue', 'encerrada_em' => now()->utc()]);
        app(EnviarMensagem::class)->processarMensagem($msg2->id, 'teste');
        $this->assertSame('suspenso', $msg2->fresh()->status);

        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'lembrete.programado') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        $outroTitular = $this->pessoa('Outro Titular', '5571955554444');
        $this->designacao($outroTitular);
        app(ProgramarLembretes::class)->registrarConsentimento($outroTitular->id, true, $this->conta($outroTitular));
        $antes = MensagemSaida::query()->count();
        try {
            app(ProgramarLembretes::class)->executar('teste');
            $this->fail('Falha de trilha deveria reverter execução.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($antes, MensagemSaida::query()->count());
    }

    public function test_consentimento_exige_proprio_titular_e_retirada_suspende_envio(): void
    {
        $gestor = $this->gestor();
        $this->prepararEnvio($gestor);
        $this->criarModeloLembrete($gestor);
        $titular = $this->pessoa('Titular Consentimento', '5571933332222');
        $contaTitular = $this->conta($titular);
        $designacao = $this->designacao($titular);
        $servico = app(ProgramarLembretes::class);
        try {
            $servico->registrarConsentimento($titular->id, true, $gestor);
            $this->fail('Gestor não pode consentir em nome de terceiro.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $servico->configurar([7], null, true, true, 'lembrete_mandato', 0, $gestor);
        $servico->habilitar(true, 1, $gestor);
        $this->actingAs($gestor)->post('/admin/lembretes/consentimento', ['pessoa_id' => $titular->id, 'autorizado' => 1])->assertNotFound();

        $this->actingAs($contaTitular)->get('/conta/consentimento-lembretes')->assertOk()->assertDontSee('5571933332222');
        $this->actingAs($contaTitular)->post('/conta/consentimento-lembretes', ['autorizado' => 1])->assertRedirect();
        $this->assertTrue($servico->consentimentoVigente($titular));
        $servico->executar('teste');
        $msg = MensagemSaida::query()->where('origem', 'rotina')->firstOrFail();
        $this->assertSame('pendente', $msg->status);

        $this->actingAs($contaTitular)->post('/conta/consentimento-lembretes', [])->assertRedirect();
        $this->assertFalse($servico->consentimentoVigente($titular));
        app(EnviarMensagem::class)->processarMensagem($msg->id, 'teste');
        $this->assertSame('suspenso', $msg->fresh()->status);
        Http::assertNothingSent();
        $this->assertDatabaseHas('auditorias', ['acao' => 'lembrete.consentimento_alterado', 'usuario_id' => $contaTitular->id]);
        $this->assertSame('ativo', $designacao->fresh()->status);
    }
}
