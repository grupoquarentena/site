<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ConsultarTrilha;
use App\Funcionalidades\Identidade\DescarteAutorizado;
use App\Funcionalidades\Identidade\LeituraSensivel;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Identidade\RetificarRegistro;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\EncerrarMandato;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsultarTrilhaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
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
        $pessoa = $this->pessoa('Gestor Trilha');
        $u = $this->conta($pessoa, 'gestor-trilha-'.Str::random(4).'@example.invalid');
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

    private function evento(array $dados): Auditoria
    {
        return app(RegistrarAuditoria::class)->registrar(array_merge([
            'acao' => 'teste.evento',
            'origem' => 'web',
            'modulo' => 'teste',
            'entidade' => 'sintetica',
            'entidade_id' => '1',
        ], $dados));
    }

    public function test_acesso_negado_e_id_inexistente(): void
    {
        $gestor = $this->gestor();
        $evento = $this->evento(['acao' => 'teste.um', 'usuario_id' => $gestor->id]);
        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-trilha@example.invalid');

        $this->get('/admin/trilha')->assertRedirect(route('entrar.form'));
        $this->actingAs($comum)->get('/admin/trilha')->assertForbidden();
        $this->actingAs($comum)->get('/admin/trilha/'.$evento->id)->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'auditoria.acesso.negado', 'usuario_id' => $comum->id]);

        // Não revela existência/ausência de IDs a quem não tem consulta institucional.
        $this->actingAs($comum)->get('/admin/trilha/999999')->assertForbidden();
        $this->actingAs($gestor)->get('/admin/trilha/999999')->assertNotFound();
    }

    public function test_listagem_com_filtros_d2_e_projecao_redigida(): void
    {
        $gestor = $this->gestor();
        $outro = $this->conta($this->pessoa('Outro Ator'), 'outro-atortrilha@example.invalid');
        $this->evento([
            'acao' => 'teste.dia1',
            'usuario_id' => $gestor->id,
            'origem' => 'web',
            'entidade' => 'pessoas',
            'entidade_id' => '10',
            'correlacao_id' => '11111111-1111-4111-8111-111111111111',
            'ocorrido_em' => CarbonImmutable::parse('2026-12-10 12:00', 'UTC'),
            'antes' => ['senha' => 'segredo-x', 'nome' => 'João'],
        ]);
        $this->evento([
            'acao' => 'teste.dia1tarde',
            'usuario_id' => $outro->id,
            'origem' => 'job',
            'ator_tipo' => 'job',
            'ator_referencia' => 'job:conciliacao',
            'ocorrido_em' => CarbonImmutable::parse('2026-12-11 02:30', 'UTC'),
        ]);
        $this->evento([
            'acao' => 'teste.dia2',
            'usuario_id' => $gestor->id,
            'ocorrido_em' => CarbonImmutable::parse('2026-12-11 03:00', 'UTC'),
        ]);

        $servico = app(ConsultarTrilha::class);
        $this->assertSame(2, $servico->filtrar(['de' => '2026-12-10', 'ate' => '2026-12-10'])->total());
        $this->assertSame(1, $servico->filtrar(['de' => '2026-12-11'])->total());
        $this->assertSame(2, $servico->filtrar(['usuario_id' => $gestor->id])->total());
        $this->assertSame(1, $servico->filtrar(['origem' => 'job'])->total());
        $this->assertSame(1, $servico->filtrar(['entidade' => 'pessoas'])->total());
        $this->assertSame(1, $servico->filtrar(['correlacao_id' => '11111111-1111-4111-8111-111111111111'])->total());
        $this->assertSame(1, $servico->filtrar(['acao' => 'teste.dia2'])->total());

        $projecao = $servico->filtrar(['acao' => 'teste.dia1'])->first();
        $this->assertSame('[redigido]', $projecao['antes']['senha'] ?? null);
        $this->assertSame('João', $projecao['antes']['nome'] ?? null);
        $this->assertArrayNotHasKey('password', $projecao);

        // Página com filtros e paginação não escapa do escopo; parâmetro desconhecido é rejeitado.
        $this->actingAs($gestor)->get('/admin/trilha?acao=teste.dia1')
            ->assertOk()->assertSee('teste.dia1')->assertDontSee('Outro Ator');
        $this->actingAs($gestor)->get('/admin/trilha')->assertOk()->assertSee('teste.dia2')->assertSee('job:conciliacao');
        $this->actingAs($gestor)->get('/admin/trilha?foo=bar')->assertStatus(400);
        $this->actingAs($gestor)->get('/admin/trilha?de=2027-02-30')->assertSessionHasErrors('de');
        $this->actingAs($gestor)->get('/admin/trilha?acao=inexistente')->assertOk()->assertSee('Nenhum evento encontrado');
    }

    public function test_detalhe_e_leitura_sensivel_auditada_sem_cascata(): void
    {
        $gestor = $this->gestor();
        $evento = $this->evento([
            'acao' => 'teste.detalhe',
            'usuario_id' => $gestor->id,
            'antes' => ['token' => 'abc', 'campo' => 'visivel'],
        ]);

        $this->actingAs($gestor)->get('/admin/trilha/'.$evento->id)
            ->assertOk()->assertSee('teste.detalhe')->assertSee('[redigido]')->assertSee('visivel');

        $lido = Auditoria::query()->where('acao', 'trilha.detalhe.lido')->get();
        $this->assertCount(1, $lido);
        $this->assertSame((string) $evento->id, $lido[0]->entidade_id);
        $this->assertSame('leitura_sensivel', $lido[0]->tipo_acesso);
        $this->assertNull($lido[0]->depois_redigido);

        // Sem edição/exclusão por rota normal.
        $this->actingAs($gestor)->post('/admin/trilha', [])->assertStatus(405);
        $this->actingAs($gestor)->delete('/admin/trilha/'.$evento->id)->assertStatus(405);
        $metodos = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'admin/trilha'))
            ->flatMap(fn ($r) => $r->methods())->unique()->values()->all();
        $this->assertSame([], array_values(array_diff($metodos, ['GET', 'HEAD'])));
    }

    public function test_retificacao_oficial_exige_motivo_e_audita_atomicamente(): void
    {
        $gestor = $this->gestor();
        $servico = app(RetificarRegistro::class);

        try {
            $servico->retificar('pautas', '42', ['estado' => 'rascunho'], ['estado' => 'final'], '   ', $gestor);
            $this->fail('Motivo vazio deveria ser rejeitado.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, Auditoria::query()->where('acao', 'registro.retificado')->count());

        $servico->retificar('pautas', '42', ['estado' => 'rascunho', 'senha' => 'x'], ['estado' => 'final'], 'Correção aprovada', $gestor);
        $audit = Auditoria::query()->where('acao', 'registro.retificado')->firstOrFail();
        $this->assertSame('Correção aprovada', $audit->justificativa);
        $this->assertSame('42', $audit->entidade_id);
        $this->assertSame('[redigido]', $audit->antes_redigido['senha'] ?? null);
        $this->assertSame('final', $audit->depois_redigido['estado'] ?? null);

        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'registro.retificado') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(RetificarRegistro::class)->retificar('pautas', '43', [], [], 'Com falha', $gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, Auditoria::query()->where('acao', 'registro.retificado')->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
    }

    public function test_descarte_autorizado_so_com_politica_homologada_e_sem_reter_pii(): void
    {
        $gestor = $this->gestor();
        $servico = app(DescarteAutorizado::class);

        try {
            $servico->executar('sintetica', ['Maria Secreta'], fn ($d) => count($d), 'PARECER-1', $gestor);
            $this->fail('Classe não homologada deveria ser negada.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        config(['auditoria.descarte_classes_homologadas' => ['sintetica']]);
        try {
            $servico->executar('sintetica', ['Maria Secreta'], fn ($d) => count($d), '  ', $gestor);
            $this->fail('Fundamento vazio deveria ser rejeitado.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $descartados = [];
        $resultado = $servico->executar('sintetica', ['Maria Secreta', 'João Reservado'], function (array $dados) use (&$descartados): int {
            $descartados = $dados;
            array_splice($dados, 0);

            return 2;
        }, 'PARECER-2', $gestor);

        $this->assertSame(['classe' => 'sintetica', 'registros' => 2], $resultado);
        $this->assertCount(2, $descartados);
        $audit = Auditoria::query()->where('acao', 'descarte.autorizado')->firstOrFail();
        $this->assertSame(['classe' => 'sintetica', 'registros' => 2], $audit->depois_redigido);
        $this->assertStringNotContainsString('Maria Secreta', json_encode($audit->depois_redigido));
    }

    public function test_paginacao_por_page_e_segregacao_de_modulos_reservados(): void
    {
        $gestor = $this->gestor();
        for ($i = 0; $i < 27; $i++) {
            $this->evento(['acao' => 'teste.pagina', 'ocorrido_em' => CarbonImmutable::parse('2026-12-10 12:00', 'UTC')->addSeconds($i)]);
        }
        $this->evento(['acao' => 'teste.financeiro', 'modulo' => 'financeiro']);
        $this->evento(['acao' => 'teste.kit', 'modulo' => 'kit']);

        $servico = app(ConsultarTrilha::class);
        $this->assertSame(27, $servico->filtrar(['acao' => 'teste.pagina'])->total());
        $this->assertSame(0, $servico->filtrar(['acao' => 'teste.financeiro'])->total());
        $this->assertSame(0, $servico->filtrar(['acao' => 'teste.kit'])->total());

        $this->actingAs($gestor)->get('/admin/trilha')->assertOk();
        $this->actingAs($gestor)->get('/admin/trilha?page=2')->assertOk();
        $this->actingAs($gestor)->get('/admin/trilha?page=2')->assertDontSee('teste.financeiro');
        $this->actingAs($gestor)->get('/admin/trilha?pagina=2')->assertStatus(400);

        $financeiro = Auditoria::query()->where('acao', 'teste.financeiro')->firstOrFail();
        $this->actingAs($gestor)->get('/admin/trilha/'.$financeiro->id)->assertNotFound();
        $this->assertTrue($financeiro->visivelPara('financeiro'));
        $this->assertFalse($financeiro->visivelPara('institucional'));
        $this->assertTrue($financeiro->projetar('institucional')['redigido'] ?? false);

        $this->evento(['acao' => 'teste.metadados', 'ip_origem' => '203.0.113.5', 'user_agent' => 'AgenteSintetico/1.0']);
        $comIp = Auditoria::query()->where('acao', 'teste.metadados')->firstOrFail();
        $this->assertNull($comIp->projetar('institucional')['ip_origem']);
        $this->assertNull($comIp->projetar('institucional')['user_agent']);
        $this->assertSame('203.0.113.5', $comIp->projetar('integral')['ip_origem']);
    }

    public function test_retificacao_versiona_fonte_sintetica_e_reverte_com_falha_da_trilha(): void
    {
        $gestor = $this->gestor();
        Schema::create('registros_sinteticos', function ($table): void {
            $table->id();
            $table->string('estado');
            $table->unsignedInteger('versao')->default(1);
        });
        DB::table('registros_sinteticos')->insert(['id' => 1, 'estado' => 'rascunho', 'versao' => 1]);
        DB::table('registros_sinteticos')->insert(['id' => 2, 'estado' => 'rascunho', 'versao' => 1]);

        $servico = app(RetificarRegistro::class);
        $resultado = $servico->retificar('registros_sinteticos', '1', ['estado' => 'rascunho', 'versao' => 1], ['estado' => 'final', 'versao' => 2], 'Correção aprovada', $gestor, function () {
            DB::table('registros_sinteticos')->where('id', 1)->update(['estado' => 'final', 'versao' => 2]);

            return 2;
        });
        $this->assertSame(2, $resultado);
        $this->assertSame('final', DB::table('registros_sinteticos')->where('id', 1)->value('estado'));

        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'registro.retificado') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(RetificarRegistro::class)->retificar('registros_sinteticos', '2', ['estado' => 'rascunho'], ['estado' => 'final'], 'Com falha', $gestor, function () {
                DB::table('registros_sinteticos')->where('id', 2)->update(['estado' => 'final']);
            });
            $this->fail('Falha de trilha deveria reverter a retificação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('rascunho', DB::table('registros_sinteticos')->where('id', 2)->value('estado'));
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
    }

    public function test_cobertura_de_entradas_entregues_regressao(): void
    {
        $gestor = $this->gestor();
        $titular = $this->pessoa('Pessoa Cobertura');
        $designacao = DesignacaoServico::query()->create([
            'pessoa_id' => $titular->id,
            'encargo_id' => Encargo::query()->where('codigo', 'TR')->firstOrFail()->id,
            'inicio' => '2026-12-01T03:00:00+00:00',
            'termino' => '2027-02-01T03:00:00+00:00',
            'status' => 'ativo',
            'motivo' => 'Cobertura',
            'decisao_ref' => 'DELIB-COB',
        ]);
        $designacao->forceFill(['revisao' => 1])->save();

        // Login aceito e logout reais.
        $this->post('/entrar', ['email' => $gestor->email, 'password' => 'uma-senha-segura']);
        $this->assertDatabaseHas('auditorias', ['acao' => 'autenticacao.login.aceito']);
        $this->post('/sair');
        $this->assertDatabaseHas('auditorias', ['acao' => 'autenticacao.logout']);

        // Login recusado não revela e registra evento.
        $this->post('/sair');
        $this->post('/entrar', ['email' => 'ninguem@example.invalid', 'password' => 'errada']);

        // Leitura de contato privado auditada sem conteúdo.
        app(LeituraSensivel::class)->registrarContato($gestor, $titular, 'detalhe');
        $this->assertDatabaseHas('auditorias', ['acao' => 'pessoa.contato.revelado', 'entidade_id' => (string) $titular->id]);

        // Encerramento de designação com ator real e trilha.
        app(EncerrarMandato::class)->encerrar($designacao->id, 'entregue', 'Cobertura de teste', null, true, 1, $gestor);
        $this->assertDatabaseHas('auditorias', ['acao' => 'mandato.encerrado', 'entidade_id' => (string) $designacao->id]);

        $this->assertGreaterThanOrEqual(5, Auditoria::query()->count());
    }
}
