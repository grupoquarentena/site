<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\EnviarMensagem;
use App\Funcionalidades\Comunicacao\VersionarModelo;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Models\Auditoria;
use App\Models\CredencialIntegracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\GrupoMensagem;
use App\Models\Integracao;
use App\Models\ModeloMensagem;
use App\Models\Pessoa;
use App\Models\Usuario;
use App\Models\VersaoModelo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModeloMensagemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 12:00:00', 'UTC'));
        config([
            'comunicacao.integracoes.hosts_permitidos' => ['integracoes.example.com'],
            'comunicacao.mensagens.rate_limit_por_minuto' => 100,
            'comunicacao.mensagens.circuit_breaker_falhas' => 100,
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
        $p = $this->pessoa('Gestor Modelos');
        $u = $this->conta($p);
        $e = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create(['pessoa_id' => $p->id, 'encargo_id' => $e->id, 'inicio' => now()->subDay(), 'termino' => now()->addDays(30), 'status' => 'ativo']);

        return $u;
    }

    private function grupo(Usuario $gestor): GrupoMensagem
    {
        return app(EnviarMensagem::class)->autorizarGrupo('Grupo Modelos', '120363000000000010@g.us', 'servico', $gestor);
    }

    private function prepararEnvio(Usuario $gestor): void
    {
        $i = Integracao::query()->create(['chave' => 'evolution', 'nome' => 'Evolution', 'endpoint' => 'https://integracoes.example.com/api', 'versao_api' => 'v2', 'ativo' => true, 'editavel_por' => 'CG,SG', 'escopo' => 'comunicacao', 'revisao' => 2]);
        CredencialIntegracao::query()->create(['integracao_id' => $i->id, 'provedor' => 'evolution', 'segredo_ref' => 'db', 'segredo_cifrado' => 'segredo-super-secreto-123', 'rotacionado_em' => now()->utc(), 'versao' => 1, 'confirmada_em' => now()->utc(), 'endpoint_confirmado' => 'https://integracoes.example.com/api']);
        app(EnviarMensagem::class)->definirHabilitada(true, $gestor);
    }

    public function test_editar_prever_aprovar_versionar_e_imutabilidade_sem_envio(): void
    {
        $gestor = $this->gestor();
        $comum = $this->conta($this->pessoa('Comum'));
        $this->get('/admin/modelos')->assertRedirect(route('entrar.form'));
        $this->actingAs($comum)->get('/admin/modelos')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'modelo.acesso.negado', 'usuario_id' => $comum->id]);

        $conteudo = 'Olá {{ nome_grupo }}! Protocolo {{ protocolo }}, prazo {{ prazo }}.';
        $this->actingAs($gestor)->post('/admin/modelos/previa', ['conteudo' => $conteudo, 'tipo_previa' => 'teste'])
            ->assertRedirect()->assertSessionHas('previa', fn (string $p): bool => str_contains($p, 'Grupo Exemplo') && str_contains($p, 'PROT-0001'));
        $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'comando_kit', 'nome' => 'Kit', 'tipo' => 'comando', 'conteudo' => '!kit — fora', 'versao_esperada' => 0])->assertSessionHasErrors('conteudo');
        $this->assertSame(0, ModeloMensagem::query()->count());
        Queue::assertNothingPushed();

        $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'aviso_servico', 'nome' => 'Aviso de serviço', 'tipo' => 'mensagem', 'conteudo' => $conteudo, 'versao_esperada' => 0])
            ->assertRedirect();
        $modelo = ModeloMensagem::query()->where('chave', 'aviso_servico')->firstOrFail();
        $this->assertFalse($modelo->ativo);
        $this->assertSame(0, (int) $modelo->versao);
        $this->assertSame(1, (int) $modelo->revisao);
        $v1 = VersaoModelo::query()->firstOrFail();
        $this->assertNull($v1->aprovado_em);
        $this->assertStringNotContainsString('Olá {{', (string) json_encode($v1->toArray()));
        $this->assertStringNotContainsString('Olá {{', (string) json_encode(Auditoria::query()->where('acao', 'modelo.versao_salva')->firstOrFail()->toArray()));

        $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'aviso_servico', 'nome' => 'Aviso', 'tipo' => 'mensagem', 'conteudo' => 'Outra edição', 'versao_esperada' => 0])
            ->assertSessionHasErrors('conteudo');
        $this->actingAs($gestor)->post('/admin/modelos/previa', ['modelo_id' => $modelo->id, 'versao' => 1])->assertRedirect()->assertSessionHas('previa_aprovacao');
        $previaId1 = (int) session('previa_aprovacao')['previa_id'];
        $this->actingAs($gestor)->get('/admin/modelos')->assertOk()->assertSee('name="previa_id" value="'.$previaId1.'"', false);
        $this->actingAs($gestor)->post('/admin/modelos/aprovar', ['modelo_id' => $modelo->id, 'versao' => 1, 'revisao_esperada' => 1, 'previa_id' => $previaId1])->assertRedirect();
        $this->assertTrue($modelo->fresh()->ativo);
        $this->assertSame(1, (int) $modelo->fresh()->versao);
        $this->assertNotNull($v1->fresh()->aprovado_em);

        $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'aviso_servico', 'nome' => 'Aviso de serviço', 'tipo' => 'mensagem', 'conteudo' => 'Novo texto {{ categoria }}.', 'versao_esperada' => 2])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/modelos/previa', ['modelo_id' => $modelo->id, 'versao' => 2])->assertRedirect();
        $previaId2 = (int) session('previa_aprovacao')['previa_id'];
        $this->actingAs($gestor)->post('/admin/modelos/aprovar', ['modelo_id' => $modelo->id, 'versao' => 2, 'revisao_esperada' => 3, 'previa_id' => $previaId2])->assertRedirect();
        $this->assertSame(2, (int) $modelo->fresh()->versao);
        $this->assertSame($conteudo, $v1->fresh()->getAttribute('conteudo_cipher'));
        $this->actingAs($gestor)->post('/admin/modelos/aprovar', ['modelo_id' => $modelo->id, 'versao' => 1, 'revisao_esperada' => 4, 'previa_id' => $previaId1])->assertSessionHasErrors('aprovar');
        $this->actingAs($gestor)->get('/admin/modelos')->assertOk()->assertSee('aviso_servico')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    }

    public function test_rejeita_variavel_privada_html_codigo_sql_shell_e_revogacao(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'teste_invalido', 'nome' => 'Teste', 'tipo' => 'mensagem', 'conteudo' => 'Texto {{ email }}', 'versao_esperada' => 0])->assertSessionHasErrors('conteudo');
        foreach (['<script>alert(1)</script>', '<?php echo 1;', 'SELECT * FROM usuarios', 'SELECT/*x*/1', '; rm -rf /', 'echo x && rm -rf /', 'bash -c "echo pronto"', 'curl https://exemplo.invalid', 'contato@example.invalid', 'Telefone 11999999999', 'CPF 123.456.789-09', 'CNPJ 12.345.678/0001-95', 'Use a senha 123', '{{ variavel_desconhecida }}', 'javascript:alert(1)'] as $i => $texto) {
            $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'teste_invalido', 'nome' => 'Teste', 'tipo' => 'mensagem', 'conteudo' => $texto, 'versao_esperada' => 0])->assertSessionHasErrors('conteudo');
            $this->actingAs($gestor)->post('/admin/modelos/previa', ['conteudo' => $texto])->assertSessionHasErrors('conteudo');
        }
        $this->assertSame(0, ModeloMensagem::query()->count());

        $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'comando_ajuda', 'nome' => 'Ajuda', 'tipo' => 'comando', 'conteudo' => '!ajuda — use !ajuda para instruções.', 'versao_esperada' => 0])->assertRedirect();
        $modelo = ModeloMensagem::query()->firstOrFail();
        $this->actingAs($gestor)->post('/admin/modelos/previa', ['modelo_id' => $modelo->id, 'versao' => 1])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/modelos/aprovar', ['modelo_id' => $modelo->id, 'versao' => 1, 'revisao_esperada' => 1, 'previa_id' => (int) session('previa_aprovacao')['previa_id']])->assertRedirect();
        DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->update(['status' => 'entregue']);
        $this->actingAs($gestor)->post('/admin/modelos/salvar', ['chave' => 'comando_ajuda', 'nome' => 'Ajuda', 'tipo' => 'comando', 'conteudo' => 'Outro texto', 'versao_esperada' => 2])->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'modelo.acesso.negado', 'usuario_id' => $gestor->id]);
        $this->assertSame(2, (int) $modelo->fresh()->revisao);
    }

    public function test_envio_usa_versao_aprovada_capturada_e_nao_migra_pendente_para_versao_nova(): void
    {
        $gestor = $this->gestor();
        $this->prepararEnvio($gestor);
        $grupo = $this->grupo($gestor);
        $servicoModelo = app(VersionarModelo::class);
        $servicoModelo->salvar('teste_institucional_v1', 'Teste institucional', 'mensagem', 'Versão um aprovada.', 0, $gestor);
        $modelo = ModeloMensagem::query()->firstOrFail();
        $servicoModelo->aprovar($modelo->id, 1, 1, $gestor, (int) $servicoModelo->registrarPrevia($modelo->id, 1, $gestor)->getKey());
        $mensagem = app(EnviarMensagem::class)->enviarTesteInstitucional($grupo->id, $gestor);
        $this->assertSame($modelo->id, $mensagem->modelo_id);
        $this->assertSame(1, (int) $mensagem->modelo_versao);

        $servicoModelo->salvar('teste_institucional_v1', 'Teste institucional', 'mensagem', 'Versão dois aprovada.', 2, $gestor);
        $servicoModelo->aprovar($modelo->id, 2, 3, $gestor, (int) $servicoModelo->registrarPrevia($modelo->id, 2, $gestor)->getKey());
        $mensagens = [];
        Http::fake(function ($request) use (&$mensagens) {
            $mensagens[] = $request['text'];

            return Http::response(['key' => ['id' => 'ext-'.count($mensagens)]], 200, ['Content-Type' => 'application/json']);
        });
        app(EnviarMensagem::class)->processarMensagem($mensagem->id, 'teste');
        $this->assertSame(['Versão um aprovada.'], $mensagens);
        $nova = app(EnviarMensagem::class)->enviarTesteInstitucional($grupo->id, $gestor);
        $this->assertSame(2, (int) $nova->modelo_versao);
        app(EnviarMensagem::class)->processarMensagem($nova->id, 'teste');
        $this->assertSame(['Versão um aprovada.', 'Versão dois aprovada.'], $mensagens);

        $pendente = app(EnviarMensagem::class)->enviarTesteInstitucional($grupo->id, $gestor);
        $servicoModelo->desativar($modelo->id, 4, $gestor);
        app(EnviarMensagem::class)->processarMensagem($pendente->id, 'teste');
        $this->assertSame('suspenso', $pendente->fresh()->status);
        $this->assertSame(2, count($mensagens));
    }

    public function test_falha_de_trilha_reverte_aprovacao_e_conflito_preserva_revisao(): void
    {
        $gestor = $this->gestor();
        $servico = app(VersionarModelo::class);
        $servico->salvar('aviso_teste', 'Aviso', 'mensagem', 'Texto simples.', 0, $gestor);
        $modelo = ModeloMensagem::query()->firstOrFail();
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'modelo.versao_aprovada') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(VersionarModelo::class)->aprovar($modelo->id, 1, 1, $gestor, (int) app(VersionarModelo::class)->registrarPrevia($modelo->id, 1, $gestor)->getKey());
            $this->fail('Falha de trilha deve reverter aprovação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertFalse($modelo->fresh()->ativo);
        $this->assertNull(VersaoModelo::query()->firstOrFail()->aprovado_em);
        $this->expectException(ConflitoRevisaoException::class);
        app(VersionarModelo::class)->salvar('aviso_teste', 'Aviso', 'mensagem', 'Outro.', 0, $gestor);
    }
}
