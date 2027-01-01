<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\DelegarCapacidade;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Permissao;
use App\Models\PermissaoUsuario;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class DelegarCapacidadeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00', 'America/Bahia'));
        app(CatalogoEncargos::class)->garantir();
        foreach ([
            ['chave' => 'gestao_pessoas', 'descricao' => 'Gestão de pessoas', 'dominio' => 'identidade'],
            ['chave' => 'gestao_contas', 'descricao' => 'Gestão de contas', 'dominio' => 'identidade'],
            ['chave' => 'gestao_encargos', 'descricao' => 'Gestão do catálogo de encargos', 'dominio' => 'servico'],
            ['chave' => 'gestao_designacoes', 'descricao' => 'Gestão de designações', 'dominio' => 'servico'],
        ] as $p) {
            if (Permissao::query()->where('chave', $p['chave'])->doesntExist()) {
                Permissao::query()->create($p);
            }
        }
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

    private function conta(Pessoa $pessoa, string $email, bool $ativo = true): Usuario
    {
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => 'uma-senha-segura',
            'ativo' => $ativo,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    private function gestor(): Usuario
    {
        $pessoa = $this->pessoa('Gestor Delegacoes');
        $u = $this->conta($pessoa, 'gestor-del-'.Str::random(4).'@example.invalid');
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

    private function habilitarD6(array $permitidas = ['gestao_pessoas', 'gestao_designacoes']): void
    {
        config([
            'identidade.delegacoes_habilitadas' => true,
            'identidade.delegacoes_permitidas_d6' => $permitidas,
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(Usuario $destinatario, string $chave = 'gestao_pessoas', array $extra = []): array
    {
        return array_merge([
            'usuario_id' => $destinatario->id,
            'permissao_chave' => $chave,
            'inicio' => '2026-12-01',
            'termino' => '2026-12-31',
            'escopo' => 'leitura',
            'motivo' => 'Necessidade temporária aprovada pela Mesa',
            'confirmo_ciencia' => '1',
        ], $extra);
    }

    public function test_d6_desabilitado_nega_confirmacao(): void
    {
        $gestor = $this->gestor();
        $destinatario = $this->conta($this->pessoa('Pessoa Destino'), 'destino-d6@example.invalid');
        config(['identidade.delegacoes_habilitadas' => false, 'identidade.delegacoes_permitidas_d6' => []]);

        $this->actingAs($gestor)->get('/admin/delegacoes')->assertOk()->assertSee('Delegação desabilitada por configuração operacional')->assertSee('D6');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario))->assertStatus(503);

        $this->assertSame(0, PermissaoUsuario::query()->count());
        $this->assertFalse(app(Capacidades::class)->pode($destinatario->pessoa_id, 'gestao_pessoas'));
    }

    public function test_concessao_delimitada_cria_origem_excepcional_e_prazo_d2(): void
    {
        $this->habilitarD6();
        $gestor = $this->gestor();
        $destino = $this->pessoa('Pessoa Delegada');
        $destinatario = $this->conta($destino, 'delegada@example.invalid');

        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario))
            ->assertRedirect(route('admin.delegacoes.index'));

        $delegacao = PermissaoUsuario::query()->firstOrFail();
        $this->assertSame($destinatario->id, $delegacao->usuario_id);
        $this->assertSame($gestor->id, $delegacao->concedida_por_usuario_id);
        $this->assertSame(1, $delegacao->revisao);
        $this->assertSame('2026-12-01 03:00:00', $delegacao->inicio->utc()->format('Y-m-d H:i:s'));
        // Término civil inclusivo 2026-12-31 → limite exclusivo 2027-01-01 00:00 America/Bahia = 03:00 UTC.
        $this->assertSame('2027-01-01 03:00:00', $delegacao->validade->utc()->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('auditorias', ['acao' => 'delegacao.concedida', 'entidade_id' => (string) $delegacao->id]);

        $capacidades = app(Capacidades::class);
        $inicio = CarbonImmutable::parse('2026-12-01 00:00', 'America/Bahia');
        $limite = CarbonImmutable::parse('2027-01-01 00:00', 'America/Bahia');
        $meio = CarbonImmutable::parse('2026-12-15 12:00', 'America/Bahia');

        $this->assertFalse($capacidades->pode($destinatario->pessoa_id, 'gestao_pessoas', $inicio->subSecond(), 'leitura'));
        $this->assertTrue($capacidades->pode($destinatario->pessoa_id, 'gestao_pessoas', $inicio, 'leitura'));
        $this->assertTrue($capacidades->pode($destinatario->pessoa_id, 'gestao_pessoas', $meio, 'leitura'));
        $this->assertTrue($capacidades->pode($destinatario->pessoa_id, 'gestao_pessoas', $limite->subSecond(), 'leitura'));
        $this->assertFalse($capacidades->pode($destinatario->pessoa_id, 'gestao_pessoas', $limite, 'leitura'));
        $this->assertFalse($capacidades->pode($destinatario->pessoa_id, 'gestao_designacoes', $meio, 'leitura'));
        $this->assertFalse($capacidades->pode($destinatario->pessoa_id, 'tesouraria', $meio));
        // Concessor mantém a própria fonte legítima (encargo).
        $this->assertTrue($capacidades->pode((int) $gestor->pessoa_id, 'gestao_pessoas', $meio));

        // Policy de pessoas passa a permitir ao destinatário dentro do prazo (matriz via delegação).
        $this->assertTrue(Gate::forUser($destinatario)->allows('viewAny', Pessoa::class));
    }

    public function test_negativas_de_exclusividade_autodelegacao_e_destinatario(): void
    {
        $this->habilitarD6(['gestao_pessoas', 'kit_ingresso', 'tesouraria', 'root']);
        $gestor = $this->gestor();
        $destinatario = $this->conta($this->pessoa('Pessoa Negada'), 'negada@example.invalid');
        $inativa = $this->conta($this->pessoa('Pessoa Inativa', false), 'inativa@example.invalid');

        foreach (['kit_ingresso', 'tesouraria', 'root'] as $reservada) {
            $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario, $reservada))
                ->assertSessionHasErrors('permissao_chave');
        }
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario, 'gestao_encargos'))
            ->assertSessionHasErrors('permissao_chave');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($gestor, 'gestao_pessoas'))
            ->assertSessionHasErrors('permissao_chave');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario, 'gestao_pessoas', ['usuario_id' => 999999]))
            ->assertSessionHasErrors('usuario_id');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($inativa, 'gestao_pessoas'))
            ->assertSessionHasErrors('usuario_id');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario, 'gestao_pessoas', ['confirmo_ciencia' => '']))
            ->assertSessionHasErrors('confirmo_ciencia');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario, 'gestao_pessoas', ['inicio' => '2027-02-30']))
            ->assertSessionHasErrors('inicio');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario, 'gestao_pessoas', ['inicio' => '2027-01-10', 'termino' => '2027-01-05']))
            ->assertSessionHasErrors('termino');
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario, 'gestao_pessoas', ['papel' => 'CG']))
            ->assertSessionHasErrors('papel');

        $this->assertSame(0, PermissaoUsuario::query()->count());
    }

    public function test_revogacao_invalida_imediatamente_preserva_historico_e_novo_registro_e_legitimo(): void
    {
        $this->habilitarD6();
        $gestor = $this->gestor();
        $destino = $this->pessoa('Pessoa Revogada');
        $destinatario = $this->conta($destino, 'revogada@example.invalid');

        // Outra fonte legítima: designação de tesouraria permanece após revogar a delegação.
        $tr = Encargo::query()->where('codigo', 'TR')->firstOrFail();
        $designacao = DesignacaoServico::query()->create([
            'pessoa_id' => $destino->id,
            'encargo_id' => $tr->id,
            'inicio' => '2026-12-01T03:00:00+00:00',
            'termino' => '2027-02-01T03:00:00+00:00',
            'status' => 'ativo',
        ]);
        $designacao->forceFill(['revisao' => 1])->save();

        $servico = app(DelegarCapacidade::class);
        $delegacao = $servico->criar($destinatario->id, 'gestao_pessoas', '2026-12-01', '2026-12-31', 'leitura', 'Necessidade temporária', true, $gestor);
        $this->assertTrue(app(Capacidades::class)->pode($destino->id, 'gestao_pessoas', null, 'leitura'));

        $this->actingAs($gestor)->post('/admin/delegacoes/'.$delegacao->id.'/revogar', ['motivo' => 'Fim da necessidade'])
            ->assertRedirect(route('admin.delegacoes.index'));

        $delegacao->refresh();
        $this->assertNotNull($delegacao->revogada_em);
        $this->assertSame($gestor->id, $delegacao->revogada_por_usuario_id);
        $this->assertSame('Fim da necessidade', $delegacao->motivo_revogacao);
        $this->assertSame(2, $delegacao->revisao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'delegacao.revogada', 'entidade_id' => (string) $delegacao->id]);

        $capacidades = app(Capacidades::class);
        $this->assertFalse($capacidades->pode($destino->id, 'gestao_pessoas', null, 'leitura'));
        $this->assertTrue($capacidades->pode($destino->id, 'tesouraria'));
        $this->assertTrue(Gate::forUser($destinatario)->allows('viewAny', Pessoa::class) === false);

        // Revogar de novo é negado.
        $this->actingAs($gestor)->post('/admin/delegacoes/'.$delegacao->id.'/revogar', ['motivo' => 'Repetido'])
            ->assertSessionHasErrors('motivo');

        // Conceder novamente é novo registro legítimo (a revogada permanece revogada).
        $nova = $servico->criar($destinatario->id, 'gestao_pessoas', '2026-12-01', '2026-12-31', 'leitura', 'Nova necessidade', true, $gestor);
        $this->assertNotSame($delegacao->id, $nova->id);
        $this->assertNotNull($delegacao->fresh()->revogada_em);
        $this->assertNull($nova->revogada_em);
        $this->assertTrue($capacidades->pode($destino->id, 'gestao_pessoas', null, 'leitura'));

        // Login pessoal continua funcionando após revogação.
        $this->post('/sair');
        $this->post('/entrar', ['email' => 'revogada@example.invalid', 'password' => 'uma-senha-segura'])->assertRedirect('/admin');
    }

    public function test_conta_inativa_e_fim_da_autoridade_do_concedente_cortam_delegacao(): void
    {
        $this->habilitarD6();
        $gestor = $this->gestor();
        $destino = $this->pessoa('Pessoa Fina');
        $destinatario = $this->conta($destino, 'fina@example.invalid');
        $servico = app(DelegarCapacidade::class);
        $servico->criar($destinatario->id, 'gestao_designacoes', '2026-12-01', '2026-12-31', 'leitura', 'Necessidade', true, $gestor);
        $capacidades = app(Capacidades::class);
        $meio = CarbonImmutable::parse('2026-12-15 12:00', 'America/Bahia');

        $this->assertTrue($capacidades->pode($destino->id, 'gestao_designacoes', $meio, 'leitura'));
        $this->assertTrue(Gate::forUser($destinatario)->allows('viewAny', DesignacaoServico::class));

        $destinatario->update(['ativo' => false]);
        $this->assertFalse($capacidades->pode($destino->id, 'gestao_designacoes', $meio, 'leitura'));
        $destinatario->update(['ativo' => true]);
        $this->assertTrue($capacidades->pode($destino->id, 'gestao_designacoes', $meio, 'leitura'));

        // Fim da autoridade do concedente (CG encerrado) corta a delegação e não herda por pessoa.
        $cg = DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->firstOrFail();
        $cg->update(['status' => 'entregue']);
        $this->assertFalse($capacidades->pode($destino->id, 'gestao_designacoes', $meio, 'leitura'));
        $this->assertFalse(Gate::forUser($destinatario)->allows('viewAny', DesignacaoServico::class));
    }

    public function test_acesso_negado_e_listagem_redigida(): void
    {
        $this->habilitarD6();
        $gestor = $this->gestor();
        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-del@example.invalid');

        $this->get('/admin/delegacoes')->assertRedirect(route('entrar.form'));
        $this->actingAs($comum)->get('/admin/delegacoes')->assertForbidden();
        $this->actingAs($comum)->post('/admin/delegacoes', [])->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'delegacao.acesso.negado', 'usuario_id' => $comum->id]);

        $destinatario = $this->conta($this->pessoa('Pessoa Listada'), 'listada@example.invalid');
        app(DelegarCapacidade::class)->criar($destinatario->id, 'gestao_pessoas', '2026-12-01', '2026-12-31', 'leitura', 'Motivo Y', true, $gestor);

        $this->actingAs($gestor)->get('/admin/delegacoes')->assertOk()
            ->assertSee('Pessoa Listada')
            ->assertSee('gestao_pessoas')
            ->assertSee('leitura')
            ->assertSee('Motivo Y');
        $this->assertSame(1, Auditoria::query()->where('acao', 'delegacao.concedida')->count());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_d6_padrao_habilitado_permite_delegacao_de_gestao(): void
    {
        DB::table('permissoes')->where('chave', 'gestao_pessoas')->exists() || Permissao::query()->create(['chave' => 'gestao_pessoas', 'descricao' => 'Gestão de pessoas', 'dominio' => 'identidade']);
        $gestor = $this->gestor();
        $destinatario = $this->conta($this->pessoa('Pessoa Padrão D6'), 'padrao-d6@example.invalid');
        $this->assertTrue((bool) config('identidade.delegacoes_habilitadas'));
        $this->assertContains('gestao_pessoas', config('identidade.delegacoes_permitidas_d6'));
        $this->actingAs($gestor)->post('/admin/delegacoes', $this->payload($destinatario))->assertRedirect();
        $delegacao = PermissaoUsuario::query()->firstOrFail();
        $this->assertNull($delegacao->revogada_em);
        $this->assertTrue(app(Capacidades::class)->pode($destinatario->pessoa_id, 'gestao_pessoas', null, 'leitura'));
    }
}
