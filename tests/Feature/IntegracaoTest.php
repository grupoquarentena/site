<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Funcionalidades\Integracoes\ValidarIntegracao;
use App\Models\Auditoria;
use App\Models\CredencialIntegracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Integracao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class IntegracaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'comunicacao.integracoes.hosts_permitidos' => ['integracoes.example.com', 'integracoes.example.net'],
            'comunicacao.integracoes.servicos_privados_autorizados' => [],
            'comunicacao.integracoes.ips_privados_autorizados' => [],
            'comunicacao.integracoes.timeout_segundos' => 5,
            'comunicacao.integracoes.verify_path' => '/health',
        ]);
        $this->app->instance(ResolverEnderecos::class, new class extends ResolverEnderecos
        {
            /** @return list<string> */
            public function resolver(string $host): array
            {
                if ($host === 'integracoes.example.com' || $host === 'integracoes.example.net') {
                    return ['93.184.216.34'];
                }
                if ($host === 'privado.example.com') {
                    return ['10.0.0.7'];
                }
                if ($host === 'loop.example.com') {
                    return ['127.0.0.1'];
                }
                if ($host === 'hexloop.example.com') {
                    return ['::ffff:7f00:1'];
                }

                return [];
            }
        });
        Http::preventStrayRequests();
    }

    private function pessoa(string $nome, bool $ativo = true): Pessoa
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = $nome;
        $pessoa->ativo = $ativo;
        $pessoa->revisao = 1;
        $pessoa->save();

        return $pessoa;
    }

    private function conta(Pessoa $pessoa, ?string $email = null, bool $ativo = true): Usuario
    {
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email ?? 'conta-'.Str::random(6).'@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => $ativo,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    private function gestor(string $codigo = 'CG'): Usuario
    {
        $pessoa = $this->pessoa('Gestor Integração');
        $usuario = $this->conta($pessoa, 'gestor-integracao-'.Str::random(5).'@example.invalid');
        $encargo = Encargo::query()->firstOrCreate(['codigo' => $codigo], ['nome' => $codigo === 'CG' ? 'Coordenador Geral' : 'Secretário Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $usuario;
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'chave' => 'evolution',
            'endpoint' => 'https://integracoes.example.com/api',
            'versao_api' => 'v2',
            'webhook_url' => '',
            'revisao' => 0,
            'timeout_segundos' => 7,
            'max_tentativas' => 2,
        ], $extra);
    }

    public function test_anonimo_outro_encargo_e_mandato_expirado_sao_negados_com_evento(): void
    {
        $this->get('/admin/integracoes')->assertRedirect(route('entrar.form'));

        $comum = $this->conta($this->pessoa('Pessoa Sem Gestão'));
        $this->actingAs($comum)->get('/admin/integracoes')->assertForbidden();
        $this->actingAs($comum)->post('/admin/integracoes/salvar', $this->payload())->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'integracao.acesso.negado', 'usuario_id' => $comum->id]);

        $gestor = $this->gestor();
        $this->actingAs($gestor)->get('/admin/integracoes')->assertOk();
        DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->update(['status' => 'entregue']);
        $this->actingAs($gestor)->get('/admin/integracoes')->assertForbidden();
    }

    public function test_configurar_rotacionar_testar_e_ativar_sem_expor_segredo(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect()->assertSessionHas('status');
        $integracao = Integracao::query()->where('chave', 'evolution')->firstOrFail();
        $this->assertSame(1, (int) $integracao->revisao);
        $this->assertFalse($integracao->ativo);
        $this->assertSame(7, $integracao->getAttribute('parametros')['timeout_segundos']);
        $this->assertSame(7, app(ValidarIntegracao::class)->timeoutEfetivo($integracao));

        $segredo = 'segredo-super-secreto-123';
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id,
            'segredo' => $segredo,
            'revisao' => 1,
        ])->assertRedirect();
        $credencial = CredencialIntegracao::query()->firstOrFail();
        $this->assertSame(1, (int) $credencial->versao);
        $this->assertNull($credencial->confirmada_em);
        $this->assertNotSame($segredo, (string) DB::table('credenciais_integracao')->where('id', $credencial->id)->value('segredo_cifrado'));
        $this->assertArrayNotHasKey('segredo_cifrado', $credencial->toArray());
        $this->assertSame(2, (int) $integracao->fresh()->revisao);

        $respostaIndex = $this->actingAs($gestor)->get('/admin/integracoes')->assertOk()->assertDontSee($segredo);
        $this->assertStringContainsString('no-store', (string) $respostaIndex->headers->get('Cache-Control'));

        Http::fake(['https://integracoes.example.com/api/health' => Http::response([['name' => 'teste']], 200, ['Content-Type' => 'application/json'])]);
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect()->assertSessionHas('status');
        $this->assertNotNull($credencial->fresh()->confirmada_em);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://integracoes.example.com/api/health'
            && $request->hasHeader('Authorization', 'Bearer '.$segredo));
        $auditoriaTeste = Auditoria::query()->where('acao', 'integracao.testada')->firstOrFail();
        $this->assertStringNotContainsString($segredo, (string) json_encode($auditoriaTeste->toArray()));

        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 2,
            'ativo' => '1',
        ]))->assertRedirect();
        $this->assertTrue($integracao->fresh()->ativo);
        $this->assertSame(1, CredencialIntegracao::query()->count());
    }

    public function test_endpoint_ssrf_privado_redirect_e_payload_adulterado_sao_bloqueados(): void
    {
        $gestor = $this->gestor();
        foreach ([
            'https://127.0.0.1/api',
            'http://integracoes.example.com/api',
            'https://localhost/api',
            'https://169.254.169.254/latest',
            'https://integracoes.example.com/api?token=abc',
            'https://user:pass@integracoes.example.com/api',
        ] as $url) {
            $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload(['endpoint' => $url]))
                ->assertSessionHasErrors('endpoint');
        }
        $this->assertSame(0, Integracao::query()->count());
        $this->assertNull(session()->getOldInput('endpoint'));
        $this->assertNull(session()->getOldInput('webhook_url'));

        config(['comunicacao.integracoes.hosts_permitidos' => ['privado.example.com']]);
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload(['endpoint' => 'https://privado.example.com/api']))
            ->assertSessionHasErrors('endpoint');
        $this->assertSame(0, Integracao::query()->count());

        config(['comunicacao.integracoes.servicos_privados_autorizados' => ['privado.example.com']]);
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload(['endpoint' => 'https://privado.example.com/api']))
            ->assertSessionHasErrors('endpoint');
        config(['comunicacao.integracoes.ips_privados_autorizados' => ['10.0.0.7']]);
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload(['endpoint' => 'https://privado.example.com/api']))
            ->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        Http::fake(['https://privado.example.com/api/health' => Http::response('', 302, ['Location' => 'http://127.0.0.1/'])]);
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])
            ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'falha'));
        $this->assertNull(CredencialIntegracao::query()->firstOrFail()->confirmada_em);

        config([
            'comunicacao.integracoes.hosts_permitidos' => ['loop.example.com'],
            'comunicacao.integracoes.servicos_privados_autorizados' => ['loop.example.com'],
            'comunicacao.integracoes.ips_privados_autorizados' => ['127.0.0.1'],
        ]);
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'chave' => 'evolution', 'revisao' => 2, 'endpoint' => 'https://loop.example.com/api', 'segredo' => 'nao-deve-ir-para-flash',
        ]))->assertSessionHasErrors('endpoint');
        $this->assertNull(session()->getOldInput('segredo'));

        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 2, 'papel' => 'CG', 'editavel_por' => 'todos', 'escopo' => 'financeiro', 'segredo' => 'nao-deve-ir-para-flash',
        ]))->assertSessionHasErrors(['papel', 'editavel_por', 'escopo']);
        $this->assertNull(session()->getOldInput('segredo'));
    }

    public function test_rotacao_concorrente_e_falha_preservam_versao_anterior_e_auditoria_reverte(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        $httpStatus = 200;
        Http::fake(function () use (&$httpStatus) {
            return Http::response($httpStatus === 200 ? [['name' => 'teste']] : ['erro' => 'x'], $httpStatus, ['Content-Type' => 'application/json']);
        });
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect();
        $v1 = CredencialIntegracao::query()->where('versao', 1)->firstOrFail();
        $this->assertNotNull($v1->confirmada_em);

        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-rotacionado-456', 'revisao' => 2,
        ])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-concorrente-789', 'revisao' => 2,
        ])->assertSessionHasErrors('segredo');
        $this->assertSame(2, CredencialIntegracao::query()->count());

        $httpStatus = 401;
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect();
        $this->assertNull(CredencialIntegracao::query()->where('versao', 2)->firstOrFail()->confirmada_em);
        $this->assertNotNull($v1->fresh()->confirmada_em);

        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 2,
        ]))->assertSessionHasErrors('revisao');
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 3, 'ativo' => '1', 'endpoint' => 'https://integracoes.example.net/api',
        ]))->assertSessionHasErrors('revisao');

        $aposFalha = Integracao::query()->firstOrFail();
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'integracao.testada') {
                    throw new \RuntimeException('falha de trilha');
                }

                return parent::registrar($dados);
            }
        });
        $httpStatus = 200;
        try {
            app(ValidarIntegracao::class)->testar($integracao->id, 2, $gestor);
            $this->fail('Falha de trilha deveria impedir confirmação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertNull(CredencialIntegracao::query()->where('versao', 2)->firstOrFail()->confirmada_em);
        $this->assertSame($aposFalha->revisao, $integracao->fresh()->revisao);
    }

    public function test_segredo_invalido_nao_fica_em_flash_e_blank_preserva_credencial(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'curto', 'revisao' => 1,
        ])->assertSessionHasErrors('segredo');
        $this->assertNull(session()->getOldInput('segredo'));

        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 2, 'endpoint' => 'https://integracoes.example.net/api', 'webhook_url' => 'https://integracoes.example.net/hook',
        ]))->assertRedirect();
        $this->assertSame(1, CredencialIntegracao::query()->count());
        $this->assertSame(1, CredencialIntegracao::query()->where('versao', 1)->count());
        $this->assertSame('https://integracoes.example.net/hook', $integracao->fresh()->webhook_url);
    }

    public function test_resolucao_unica_e_pinning_e_negativa_com_falha_de_trilha(): void
    {
        $resolver = new class extends ResolverEnderecos
        {
            public int $chamadas = 0;

            /** @return list<string> */
            public function resolver(string $host): array
            {
                $this->chamadas++;

                return $this->chamadas === 1 ? ['93.184.216.34'] : ['10.0.0.7'];
            }
        };
        $this->app->instance(ResolverEnderecos::class, $resolver);

        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        $resolver->chamadas = 0;
        Http::fake(['https://integracoes.example.com/api/health' => Http::response([['name' => 'teste']], 200, ['Content-Type' => 'application/json'])]);
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect();
        $this->assertSame(1, $resolver->chamadas);
        $this->assertNotNull(CredencialIntegracao::query()->firstOrFail()->confirmada_em);

        $comum = $this->conta($this->pessoa('Pessoa Negativa Trilha'));
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'integracao.acesso.negado') {
                    throw new \RuntimeException('trilha indisponível');
                }

                return parent::registrar($dados);
            }
        });
        $this->actingAs($comum)->get('/admin/integracoes')->assertStatus(503);
    }

    public function test_rotacao_desativa_integracao_ativa_e_ipv6_mapeado_loopback_e_bloqueado(): void
    {
        $gestor = $this->gestor();
        $httpStatus = 200;
        Http::fake(function () use (&$httpStatus) {
            return Http::response($httpStatus === 200 ? [['name' => 'teste']] : ['erro' => 'x'], $httpStatus, ['Content-Type' => 'application/json']);
        });
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload(['revisao' => 2, 'ativo' => '1']))->assertRedirect();
        $this->assertTrue($integracao->fresh()->ativo);
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-rotacionado-456', 'revisao' => 3,
        ])->assertRedirect();
        $this->assertFalse($integracao->fresh()->ativo);

        config([
            'comunicacao.integracoes.hosts_permitidos' => ['hexloop.example.com'],
            'comunicacao.integracoes.servicos_privados_autorizados' => ['hexloop.example.com'],
            'comunicacao.integracoes.ips_privados_autorizados' => ['127.0.0.1'],
        ]);
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'chave' => 'evolution', 'revisao' => 4, 'endpoint' => 'https://hexloop.example.com/api',
        ]))->assertSessionHasErrors('endpoint');
    }

    public function test_revalidacao_de_autoridade_no_servico_gera_negativa_auditada(): void
    {
        $gestor = $this->gestor();
        $this->mock(ValidarIntegracao::class, function ($mock): void {
            $mock->shouldReceive('testar')->andThrow(new AuthorizationException('revogada'));
        });
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => 1])->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'integracao.acesso.negado', 'usuario_id' => $gestor->id]);
    }

    public function test_troca_de_endpoint_exige_novo_teste_e_versao_mais_recente_confirmada(): void
    {
        $gestor = $this->gestor();
        $httpStatus = 200;
        Http::fake(function () use (&$httpStatus) {
            return Http::response($httpStatus === 200 ? [['name' => 'teste']] : ['erro' => 'x'], $httpStatus, ['Content-Type' => 'application/json']);
        });
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload(['revisao' => 2, 'ativo' => '1']))->assertRedirect();
        $this->assertTrue($integracao->fresh()->ativo);

        // Endpoint diferente exige novo teste mesmo com credencial confirmada no endpoint anterior.
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 3, 'endpoint' => 'https://integracoes.example.net/api',
        ]))->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 4, 'endpoint' => 'https://integracoes.example.net/api', 'ativo' => '1',
        ]))->assertSessionHasErrors('revisao');
        $this->assertFalse($integracao->fresh()->ativo);

        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 4, 'endpoint' => 'https://integracoes.example.net/api', 'ativo' => '1',
        ]))->assertRedirect();
        $this->assertTrue($integracao->fresh()->ativo);

        // Rotação nova rejeitada mantém integração desativada; versão anterior não reativa sozinha.
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-rotacionado-456', 'revisao' => 5,
        ])->assertRedirect();
        $httpStatus = 401;
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload([
            'revisao' => 6, 'endpoint' => 'https://integracoes.example.net/api', 'ativo' => '1',
        ]))->assertSessionHasErrors('revisao');
        $this->assertFalse($integracao->fresh()->ativo);
    }

    public function test_resposta_2xx_sem_json_nao_confirma_credencial(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        Http::fake(['https://integracoes.example.com/api/health' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html'])]);
        $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])
            ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'falha'));
        $this->assertNull(CredencialIntegracao::query()->firstOrFail()->confirmada_em);
    }

    public function test_json_objeto_200_nao_confirma_e_resultado_concorrente_obsoleto_e_rejeitado(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/integracoes/salvar', $this->payload())->assertRedirect();
        $integracao = Integracao::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/integracoes/rotacionar', [
            'integracao_id' => $integracao->id, 'segredo' => 'segredo-super-secreto-123', 'revisao' => 1,
        ])->assertRedirect();
        foreach (['ok' => true] as $forma) {
            Http::fake(['https://integracoes.example.com/api/health' => Http::response(json_encode($forma), 200, ['Content-Type' => 'application/json'])]);
            $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])
                ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'falha'));
            $this->assertNull(CredencialIntegracao::query()->firstOrFail()->confirmada_em);
        }
        foreach (['{}', '{"0":{}}'] as $corpo) {
            Http::fake(['https://integracoes.example.com/api/health' => Http::response($corpo, 200, ['Content-Type' => 'application/json'])]);
            $this->actingAs($gestor)->post('/admin/integracoes/testar', ['integracao_id' => $integracao->id])
                ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'falha'));
            $this->assertNull(CredencialIntegracao::query()->firstOrFail()->confirmada_em);
        }

        // Resultado atrasado não pode restaurar confirmação após outro teste/401.
        Http::fake(function (): Response {
            DB::table('integracoes')->where('id', Integracao::query()->value('id'))->update([
                'teste_seq' => (int) Integracao::query()->value('teste_seq') + 1,
            ]);

            return Http::response([['name' => 'teste']], 200, ['Content-Type' => 'application/json']);
        });
        try {
            app(ValidarIntegracao::class)->testar($integracao->id, null, $gestor);
            $this->fail('Resultado concorrente obsoleto deveria ser rejeitado.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }
        $this->assertNull(CredencialIntegracao::query()->firstOrFail()->confirmada_em);
    }
}
