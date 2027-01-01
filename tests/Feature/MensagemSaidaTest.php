<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\EnviarMensagem;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\Auditoria;
use App\Models\CredencialIntegracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\GrupoMensagem;
use App\Models\Integracao;
use App\Models\MensagemSaida;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class MensagemSaidaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 12:00:00', 'UTC'));
        config([
            'comunicacao.mensagens.habilitada' => true,
            'comunicacao.integracoes.hosts_permitidos' => ['integracoes.example.com'],
            'comunicacao.mensagens.rate_limit_por_minuto' => 100,
            'comunicacao.mensagens.circuit_breaker_falhas' => 100,
            'comunicacao.mensagens.max_tentativas' => 2,
            'comunicacao.mensagens.backoff_segundos' => [30, 120],
            'comunicacao.mensagens.evolution_instance' => 'quarentena',
        ]);
        $this->app->instance(ResolverEnderecos::class, new class extends ResolverEnderecos
        {
            /** @return list<string> */
            public function resolver(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    protected function tearDown(): void
    {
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

    private function conta(Pessoa $pessoa, ?string $email = null): Usuario
    {
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email ?? 'conta-'.Str::random(6).'@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    private function gestor(): Usuario
    {
        $pessoa = $this->pessoa('Gestor Mensagens');
        $usuario = $this->conta($pessoa, 'gestor-msg-'.Str::random(5).'@example.invalid');
        $encargo = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $usuario;
    }

    private function integracaoPronta(): Integracao
    {
        $integracao = Integracao::query()->create([
            'chave' => 'evolution',
            'nome' => 'Evolution API',
            'endpoint' => 'https://integracoes.example.com/api',
            'versao_api' => 'v2',
            'ativo' => true,
            'editavel_por' => 'CG,SG',
            'escopo' => 'comunicacao',
            'revisao' => 2,
        ]);
        CredencialIntegracao::query()->create([
            'integracao_id' => $integracao->id,
            'provedor' => 'evolution',
            'segredo_ref' => 'db:credencial_integracao',
            'segredo_cifrado' => 'segredo-super-secreto-123',
            'rotacionado_em' => now()->utc(),
            'versao' => 1,
            'confirmada_em' => now()->utc(),
            'endpoint_confirmado' => 'https://integracoes.example.com/api',
        ]);

        app(EnviarMensagem::class)->definirHabilitada(true, $this->gestor());

        return $integracao;
    }

    private function grupo(string $nome = 'Grupo Serviço', string $identificador = '120363000000000000@g.us'): GrupoMensagem
    {
        $servico = app(EnviarMensagem::class);

        return $servico->autorizarGrupo($nome, $identificador, 'servico', $this->gestor());
    }

    public function test_anonimo_sem_encargo_e_gate_negam_com_evento(): void
    {
        $this->get('/admin/mensagens')->assertRedirect(route('entrar.form'));
        $comum = $this->conta($this->pessoa('Pessoa Comum'));
        $this->actingAs($comum)->get('/admin/mensagens')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'mensagem.acesso.negado', 'usuario_id' => $comum->id]);

        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        app(EnviarMensagem::class)->definirHabilitada(false, $gestor);
        $this->actingAs($gestor)->post('/admin/mensagens/teste', ['grupo_id' => $grupo->id])->assertStatus(503);
        $this->assertSame(0, MensagemSaida::query()->count());
    }

    public function test_autorizar_grupo_e_registrar_teste_com_modelo_fixo_sem_texto_livre(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        foreach ([
            ['identificador' => '5511999999999@c.us', 'finalidade' => 'servico'],
            ['identificador' => '5511999999999', 'finalidade' => 'servico'],
            ['identificador' => '120363000000000001@g.us', 'finalidade' => 'financeiro'],
        ] as $invalido) {
            $this->actingAs($gestor)->post('/admin/mensagens/grupo', [
                'nome' => 'Inválido', 'identificador' => $invalido['identificador'], 'finalidade' => $invalido['finalidade'],
            ])->assertSessionHasErrors('identificador');
        }
        $this->assertSame(0, GrupoMensagem::query()->count());
        $identificador = '120363000000000001@g.us';
        $this->actingAs($gestor)->post('/admin/mensagens/grupo', [
            'nome' => 'Grupo Teste', 'identificador' => $identificador, 'finalidade' => 'teste_institucional',
        ])->assertRedirect();
        $grupo = GrupoMensagem::query()->firstOrFail();
        $this->assertArrayNotHasKey('identificador_cipher', $grupo->toArray());
        $this->assertNotSame($identificador, (string) DB::table('grupos_mensagem')->where('id', $grupo->id)->value('identificador_cipher'));
        $auditoriaGrupo = Auditoria::query()->where('acao', 'grupo_mensagem.autorizado')->firstOrFail();
        $this->assertStringNotContainsString($identificador, (string) json_encode($auditoriaGrupo->toArray()));

        $token = (string) Str::uuid();
        $this->actingAs($gestor)->post('/admin/mensagens/teste', [
            'grupo_id' => $grupo->id, 'chave_idempotencia' => $token, 'texto' => 'texto livre proibido',
        ])->assertSessionHasErrors('texto');
        $this->assertSame(0, MensagemSaida::query()->count());

        $this->actingAs($gestor)->post('/admin/mensagens/teste', [
            'grupo_id' => $grupo->id, 'chave_idempotencia' => $token,
        ])->assertRedirect()->assertSessionHas('status');
        $mensagem = MensagemSaida::query()->firstOrFail();
        $this->assertSame('pendente', $mensagem->status);
        $this->assertSame('teste_institucional_v1', $mensagem->modelo_chave);
        $this->assertSame(1, (int) $mensagem->modelo_versao);
        Queue::assertPushed(EnviarMensagemJob::class, fn (EnviarMensagemJob $job): bool => $job->mensagemId === $mensagem->id);
        $auditoria = Auditoria::query()->where('acao', 'mensagem.intencao_criada')->firstOrFail();
        $json = (string) json_encode($auditoria->toArray());
        $this->assertStringNotContainsString($identificador, $json);
        $this->assertStringNotContainsString('Mensagem de teste institucional', $json);

        // Reenvio da mesma chave é idempotente e não duplica intenção/job.
        $this->actingAs($gestor)->post('/admin/mensagens/teste', [
            'grupo_id' => $grupo->id, 'chave_idempotencia' => $token,
        ])->assertRedirect();
        $this->assertSame(1, MensagemSaida::query()->count());
        Queue::assertPushed(EnviarMensagemJob::class, 1);

        $this->actingAs($gestor)->get('/admin/mensagens')->assertOk()->assertDontSee($identificador)->assertDontSee('Mensagem de teste institucional sanitizada');
    }

    public function test_worker_envia_com_modelo_fixo_e_audita_sem_conteudo_ou_destino(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        $mensagem = app(EnviarMensagem::class)->enviarTesteInstitucional($grupo->id, $gestor);
        Http::fake(['https://integracoes.example.com/api/message/sendText/quarentena' => Http::response(['key' => ['id' => 'ext-123']], 200, ['Content-Type' => 'application/json'])]);
        app(EnviarMensagem::class)->processarMensagem($mensagem->id, 'teste');
        $mensagem->refresh();
        $this->assertSame('aceito_tecnico', $mensagem->status);
        $this->assertSame('ext-123', $mensagem->externo_id);
        $this->assertSame(1, (int) $mensagem->tentativas);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://integracoes.example.com/api/message/sendText/quarentena'
            && $request->hasHeader('apikey', 'segredo-super-secreto-123')
            && $request['number'] === '120363000000000000@g.us');
        $auditoria = Auditoria::query()->where('acao', 'mensagem.resultado')->firstOrFail();
        $json = (string) json_encode($auditoria->toArray());
        $this->assertStringNotContainsString('120363000000000000@g.us', $json);
        $this->assertStringNotContainsString('Mensagem de teste institucional', $json);
        $this->assertStringNotContainsString('segredo-super-secreto-123', $json);

        // Replay/segunda execução não reenvia efeito já aceito.
        $this->assertNull(app(EnviarMensagem::class)->processarMensagem($mensagem->id, 'teste'));
        Http::assertSentCount(1);
    }

    public function test_revalidacao_suspende_destino_inativo_remetente_expirado_e_flag_desligada(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        $servico = app(EnviarMensagem::class);

        $m1 = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        $grupo->update(['ativo' => false]);
        $servico->processarMensagem($m1->id, 'teste');
        $this->assertSame('suspenso', $m1->fresh()->status);

        $grupo->update(['ativo' => true]);
        $m2 = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->update(['status' => 'entregue']);
        $servico->processarMensagem($m2->id, 'teste');
        $this->assertSame('suspenso', $m2->fresh()->status);

        $outro = $this->gestor();
        $m3 = $servico->enviarTesteInstitucional($grupo->id, $outro);
        $servico->definirHabilitada(false, $outro);
        $servico->processarMensagem($m3->id, 'teste');
        $this->assertSame('suspenso', $m3->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_falha_retry_backoff_falha_definitiva_reprocessar_e_desconhecido_sem_retry(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        $servico = app(EnviarMensagem::class);
        $mensagem = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        $httpMode = '500';
        Http::fake(function () use (&$httpMode) {
            if ($httpMode === 'timeout') {
                throw new ConnectionException('timeout');
            }
            if ($httpMode === '500') {
                return Http::response('', 500);
            }

            return Http::response(['key' => ['id' => 'ext-retry']], 200, ['Content-Type' => 'application/json']);
        });
        $servico->processarMensagem($mensagem->id, 'teste');
        $mensagem->refresh();
        $this->assertSame('pendente', $mensagem->status);
        $this->assertSame(1, (int) $mensagem->tentativas);
        $this->assertNotNull($mensagem->proxima_tentativa_em);
        $this->assertNull($servico->processarMensagem($mensagem->id, 'teste'));

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 12:01:00', 'UTC'));
        $servico->processarMensagem($mensagem->id, 'teste');
        $mensagem->refresh();
        $this->assertSame('falha', $mensagem->status);
        $this->assertSame(2, (int) $mensagem->tentativas);

        $this->actingAs($gestor)->post('/admin/mensagens/reprocessar', ['mensagem_id' => $mensagem->id])->assertRedirect();
        $this->assertSame('pendente', $mensagem->fresh()->status);
        $httpMode = 'ok';
        $servico->processarMensagem($mensagem->id, 'teste');
        $this->assertSame('aceito_tecnico', $mensagem->fresh()->status);

        $incerta = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        $httpMode = 'timeout';
        $servico->processarMensagem($incerta->id, 'teste');
        $this->assertSame('desconhecido', $incerta->fresh()->status);
        $this->assertNull($servico->processarMensagem($incerta->id, 'teste'));
        try {
            $servico->reprocessar($incerta->id, $gestor);
            $this->fail('Resultado desconhecido não pode ter retry cego.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('reconciliação', $e->getMessage());
        }
    }

    public function test_rate_limit_adia_sem_chamar_provedor_e_falha_de_trilha_reverte_intencao(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        $servico = app(EnviarMensagem::class);
        $primeira = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        Http::fake(['https://integracoes.example.com/api/message/sendText/quarentena' => Http::response(['key' => ['id' => 'ext-1']], 200, ['Content-Type' => 'application/json'])]);
        $servico->processarMensagem($primeira->id, 'teste');
        config(['comunicacao.mensagens.rate_limit_por_minuto' => 1]);
        $segunda = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        $servico->processarMensagem($segunda->id, 'teste');
        $this->assertSame('pendente', $segunda->fresh()->status);
        $this->assertNotNull($segunda->fresh()->proxima_tentativa_em);
        $this->assertDatabaseHas('auditorias', ['acao' => 'mensagem.limitada']);
        Http::assertSentCount(1);

        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'mensagem.intencao_criada') {
                    throw new \RuntimeException('falha de trilha');
                }

                return parent::registrar($dados);
            }
        });
        $antes = MensagemSaida::query()->count();
        try {
            app(EnviarMensagem::class)->enviarTesteInstitucional($grupo->id, $gestor);
            $this->fail('Falha de trilha deveria reverter intenção.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($antes, MensagemSaida::query()->count());
    }

    public function test_resposta_2xx_sem_id_externo_fica_desconhecida_e_rotina_versao_obsoleta_suspende(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        $servico = app(EnviarMensagem::class);
        $mensagem = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        Http::fake(['https://integracoes.example.com/api/message/sendText/quarentena' => Http::response(['ok' => true], 200, ['Content-Type' => 'application/json'])]);
        $servico->processarMensagem($mensagem->id, 'teste');
        $this->assertSame('desconhecido', $mensagem->fresh()->status);

        $rotina = RotinaProgramada::query()->create([
            'chave' => 'lembretes_teste', 'nome' => 'Lembretes', 'ativo' => true, 'dono_modulo' => 'comunicacao',
            'versao' => 2, 'modelo_chave' => 'teste_institucional_v1',
            'destino_ref_cipher' => '120363000000000000@g.us',
        ]);
        $porRotina = MensagemSaida::query()->create([
            'grupo_id' => $grupo->id, 'modelo_chave' => 'teste_institucional_v1', 'modelo_versao' => 1,
            'dono_modulo' => 'comunicacao', 'origem' => 'rotina', 'correlacao' => (string) Str::uuid(),
            'status' => 'pendente', 'chave_idempotencia' => 'rotina:'.Str::uuid(), 'tentativas' => 0,
            'agendada_em' => now()->utc(), 'atualizado_em' => now()->utc(), 'rotina_id' => $rotina->id, 'origem_versao' => 1,
        ]);
        $servico->processarMensagem($porRotina->id, 'teste');
        $this->assertSame('suspenso', $porRotina->fresh()->status);

        $porEvento = MensagemSaida::query()->create([
            'grupo_id' => $grupo->id, 'modelo_chave' => 'teste_institucional_v1', 'modelo_versao' => 1,
            'dono_modulo' => 'comunicacao', 'origem' => 'evento', 'correlacao' => (string) Str::uuid(),
            'status' => 'pendente', 'chave_idempotencia' => 'evento:'.Str::uuid(), 'tentativas' => 0,
            'agendada_em' => now()->utc(), 'atualizado_em' => now()->utc(), 'evento_id' => null, 'papel' => 'CG',
        ]);
        $servico->processarMensagem($porEvento->id, 'teste');
        $this->assertSame('suspenso', $porEvento->fresh()->status);
    }

    public function test_processamento_interrompido_antigo_vira_desconhecido_e_nao_reenvia(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        $servico = app(EnviarMensagem::class);
        $mensagem = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        DB::table('mensagens_saida')->where('id', $mensagem->id)->update([
            'status' => 'processando', 'atualizado_em' => CarbonImmutable::now('UTC')->subMinutes(10),
        ]);
        $servico->processarPendentes();
        $this->assertSame('desconhecido', $mensagem->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_respostas_ambiguas_circuito_e_cota_contam_tentativas_efetivas(): void
    {
        $gestor = $this->gestor();
        $this->integracaoPronta();
        $grupo = $this->grupo();
        $servico = app(EnviarMensagem::class);
        $httpStatus = 502;
        Http::fake(function () use (&$httpStatus) {
            return Http::response(['erro' => 'x'], $httpStatus, ['Content-Type' => 'application/json']);
        });
        config(['comunicacao.mensagens.circuit_breaker_falhas' => 1]);
        $m1 = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        $servico->processarMensagem($m1->id, 'teste');
        $this->assertSame('desconhecido', $m1->fresh()->status);

        $m2 = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        $servico->processarMensagem($m2->id, 'teste');
        $this->assertSame('pendente', $m2->fresh()->status);
        $this->assertDatabaseHas('auditorias', ['acao' => 'mensagem.circuito_aberto']);
        Http::assertSentCount(1);

        config([
            'comunicacao.mensagens.circuit_breaker_falhas' => 100,
            'comunicacao.mensagens.rate_limit_por_minuto' => 100,
        ]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 12:05:00', 'UTC'));
        $httpStatus = 500;
        $m3 = $servico->enviarTesteInstitucional($grupo->id, $gestor);
        $servico->processarMensagem($m3->id, 'teste');
        $this->assertSame('pendente', $m3->fresh()->status);
        $this->assertSame(1, (int) $m3->fresh()->tentativas);
        Http::assertSentCount(2);
        config(['comunicacao.mensagens.rate_limit_por_minuto' => 1]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 12:05:40', 'UTC'));
        $servico->processarMensagem($m3->id, 'teste');
        $this->assertSame(1, (int) $m3->fresh()->tentativas);
        $this->assertDatabaseHas('auditorias', ['acao' => 'mensagem.limitada']);
        Http::assertSentCount(2);
    }
}
