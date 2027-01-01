<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\TestCase;

class DesignarTitularTest extends TestCase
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
        $pessoa = $this->pessoa('Gestor Designacoes');
        $usuario = $this->conta($pessoa, 'gestor-des-'.Str::random(4).'@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => now()->subDays(2),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $usuario;
    }

    private function encargo(string $codigo): Encargo
    {
        return Encargo::query()->where('codigo', $codigo)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function payload(Pessoa $pessoa, string $codigo, array $extra = []): array
    {
        return array_merge([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $this->encargo($codigo)->id,
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => 'Designação aprovada pela Mesa',
            'decisao_ref' => 'DELIB-DES-001',
        ], $extra);
    }

    public function test_anonimo_e_sem_encargo_sao_negados_com_evento(): void
    {
        $this->get('/admin/designacoes')->assertRedirect(route('entrar.form'));
        $this->get('/admin/designacoes/vagas')->assertRedirect(route('entrar.form'));

        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-des@example.invalid');
        $this->actingAs($comum)->get('/admin/designacoes')->assertForbidden();
        $this->actingAs($comum)->post('/admin/designacoes', $this->payload($this->pessoa('Alguém'), 'TR'))->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'designacao.acesso.negado', 'usuario_id' => $comum->id]);
        $this->assertSame(0, DesignacaoServico::query()->count());
    }

    public function test_designacao_autorizada_usa_d2_e_audita(): void
    {
        $gestor = $this->gestor();
        $titular = $this->pessoa('Pessoa Tesoureira');

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($titular, 'TR'))
            ->assertRedirect();

        $designacao = DesignacaoServico::query()->where('pessoa_id', $titular->id)->firstOrFail();
        $this->assertSame('ativo', $designacao->status);
        $this->assertSame('2026-12-01 03:00:00', $designacao->inicio->utc()->format('Y-m-d H:i:s'));
        // Término civil inclusivo 2027-05-31 → limite exclusivo 2027-06-01 00:00 America/Bahia = 03:00 UTC.
        $this->assertSame('2027-06-01 03:00:00', $designacao->termino->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, $designacao->revisao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'designacao.criada', 'entidade_id' => (string) $designacao->id]);

        $capacidades = app(Capacidades::class);
        $meio = CarbonImmutable::parse('2027-01-15 12:00', 'America/Bahia');
        $this->assertTrue($capacidades->pode($titular->id, 'tesouraria', $meio));
        $this->assertFalse($capacidades->pode($titular->id, 'gestao_pessoas', $meio));
    }

    public function test_fronteiras_de_vigencia_antes_no_instante_e_depois(): void
    {
        $gestor = $this->gestor();
        $titular = $this->pessoa('Pessoa Fronteira');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($titular, 'TR', [
            'inicio' => '2026-12-01',
            'termino' => '2026-12-31',
        ]))->assertRedirect();

        $capacidades = app(Capacidades::class);
        $inicio = CarbonImmutable::parse('2026-12-01 00:00', 'America/Bahia');
        $termino = CarbonImmutable::parse('2027-01-01 00:00', 'America/Bahia');

        $this->assertFalse($capacidades->pode($titular->id, 'tesouraria', $inicio->subSecond()));
        $this->assertTrue($capacidades->pode($titular->id, 'tesouraria', $inicio));
        $this->assertTrue($capacidades->pode($titular->id, 'tesouraria', $termino->subSecond()));
        $this->assertFalse($capacidades->pode($titular->id, 'tesouraria', $termino));
    }

    public function test_vagas_sao_derivadas_sem_linha_vago(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->get('/admin/designacoes/vagas')->assertOk()->assertSee('VAGO');

        $titular = $this->pessoa('Pessoa Vaga');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($titular, 'TR', [
            'inicio' => '2026-12-01',
            'termino' => '2027-12-31',
        ]))->assertRedirect();

        $this->actingAs($gestor)->get('/admin/designacoes/vagas')->assertOk()->assertSee('Pessoa Vaga');
        $this->assertSame(0, DesignacaoServico::query()->where('status', 'VAGO')->count());
    }

    public function test_sobreposicao_e_negada_e_periodo_adjacente_e_permitido(): void
    {
        $gestor = $this->gestor();
        $a = $this->pessoa('Titular A');
        $b = $this->pessoa('Titular B');

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($a, 'TR'))->assertRedirect();
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($b, 'TR', [
            'inicio' => '2027-01-01',
            'termino' => '2027-03-31',
        ]))->assertSessionHasErrors('inicio');

        // Período adjacente: D2 início inclusivo no dia seguinte ao término civil anterior.
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($b, 'TR', [
            'inicio' => '2027-06-01',
            'termino' => '2027-12-31',
        ]))->assertRedirect();
        $this->assertSame(2, DesignacaoServico::query()->where('encargo_id', $this->encargo('TR')->id)->count());
    }

    public function test_negativas_por_datas_pessoa_encargo_e_payload(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->pessoa('Pessoa Neg');
        $inativa = $this->pessoa('Pessoa Inativa', false);

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($alvo, 'TR', ['inicio' => '2027-02-30']))->assertSessionHasErrors('inicio');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($alvo, 'TR', ['inicio' => '2027-05-01', 'termino' => '2026-12-01']))->assertSessionHasErrors('termino');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($inativa, 'TR'))->assertSessionHasErrors('pessoa_id');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($alvo, 'TR', ['decisao_ref' => '']))->assertSessionHasErrors('decisao_ref');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($alvo, 'TR', ['papel' => 'CG']))->assertSessionHasErrors('papel');

        $this->encargo('TR')->update(['ativo' => false]);
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($alvo, 'TR'))->assertSessionHasErrors('pessoa_id');
        $this->assertSame(0, DesignacaoServico::query()->where('pessoa_id', $alvo->id)->count());
    }

    public function test_alteracao_de_vigencia_e_transicao_pelo_fluxo_de_encerramento(): void
    {
        $gestor = $this->gestor();
        $titular = $this->pessoa('Pessoa Encerrada');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($titular, 'TR'))->assertRedirect();
        $designacao = DesignacaoServico::query()->where('pessoa_id', $titular->id)->firstOrFail();

        // Transição de estado pelo PATCH de designações é recusada (usa o fluxo de encerramento).
        $this->actingAs($gestor)->patch('/admin/designacoes/'.$designacao->id, [
            'inicio' => '2026-12-01',
            'termino' => '2026-12-31',
            'status' => 'destituido',
            'motivo' => 'Tentativa direta',
            'decisao_ref' => 'DELIB-DES-002',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');
        $this->assertSame('ativo', $designacao->fresh()->status);

        // Ajuste de datas previstas versiona e preserva o período anterior na trilha.
        $this->actingAs($gestor)->patch('/admin/designacoes/'.$designacao->id, [
            'inicio' => '2026-12-01',
            'termino' => '2026-12-31',
            'status' => 'ativo',
            'motivo' => 'Ajuste de vigência',
            'decisao_ref' => 'DELIB-DES-003',
            'revisao' => 1,
        ])->assertRedirect();
        $designacao->refresh();
        $this->assertSame(2, $designacao->revisao);
        $this->assertSame('2027-01-01 03:00:00', $designacao->termino->utc()->format('Y-m-d H:i:s'));
        $auditoria = Auditoria::query()->where('acao', 'designacao.actualizada')->firstOrFail();
        $antes = is_string($auditoria->antes_redigido) ? json_decode($auditoria->antes_redigido, true) : $auditoria->antes_redigido;
        $this->assertSame('2027-06-01T03:00:00+00:00', $antes['termino'] ?? null);

        // Encerramento pelo fluxo próprio.
        $this->actingAs($gestor)->post('/admin/encerramentos/'.$designacao->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Renúncia confirmada',
            'confirmo_ciencia' => '1',
            'revisao' => 2,
        ])->assertRedirect(route('admin.designacoes.show', $designacao));
        $designacao->refresh();
        $this->assertSame('entregue', $designacao->status);
        $this->assertSame(3, $designacao->revisao);
        $this->assertNotNull($designacao->efetivo_em);
        $this->assertNotNull($designacao->registrado_em);
    }

    public function test_substituicao_explicita_apos_encerramento(): void
    {
        $gestor = $this->gestor();
        $a = $this->pessoa('Titular Substituido');
        $b = $this->pessoa('Titular Substituto');

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($a, 'TR'))->assertRedirect();
        $original = DesignacaoServico::query()->where('pessoa_id', $a->id)->firstOrFail();

        // Sobreposição com substituição explícita é negada enquanto o substituído está ativo (D4).
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($b, 'TR', [
            'inicio' => '2027-01-01',
            'termino' => '2027-12-31',
            'substitui_id' => $original->id,
        ]))->assertSessionHasErrors('inicio');

        $this->actingAs($gestor)->post('/admin/encerramentos/'.$original->id, [
            'estado_final' => 'entregue',
            'motivo' => 'Renúncia do titular',
            'confirmo_ciencia' => '1',
            'revisao' => 1,
        ])->assertRedirect(route('admin.designacoes.show', $original));
        $this->assertSame('entregue', $original->fresh()->status);

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($b, 'TR', [
            'inicio' => '2027-01-01',
            'termino' => '2027-12-31',
            'substitui_id' => $original->id,
        ]))->assertRedirect();

        $substituta = DesignacaoServico::query()->where('pessoa_id', $b->id)->firstOrFail();
        $this->assertSame($original->id, $substituta->substitui_id);
    }

    public function test_matriz_de_capacidades_segrega_cada_encargo(): void
    {
        $gestor = $this->gestor();
        $pessoas = [];
        foreach (['TR', 'CKI', 'MOD', 'RSG-SUP', 'RSG'] as $codigo) {
            $pessoa = $this->pessoa('Pessoa '.$codigo);
            $pessoas[$codigo] = $pessoa;
            $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($pessoa, $codigo, [
                'inicio' => '2026-12-01',
                'termino' => '2027-12-31',
            ]))->assertRedirect();
        }

        $capacidades = app(Capacidades::class);
        $meio = CarbonImmutable::parse('2027-06-15 12:00', 'America/Bahia');

        $this->assertTrue($capacidades->pode($pessoas['TR']->id, 'tesouraria', $meio));
        $this->assertFalse($capacidades->pode($pessoas['TR']->id, 'gestao_pessoas', $meio));
        $this->assertFalse($capacidades->pode($pessoas['TR']->id, 'kit_ingresso', $meio));

        $this->assertTrue($capacidades->pode($pessoas['CKI']->id, 'kit_ingresso', $meio));
        $this->assertFalse($capacidades->pode($pessoas['CKI']->id, 'tesouraria', $meio));

        $this->assertTrue($capacidades->pode($pessoas['MOD']->id, 'moderacao', $meio));
        $this->assertFalse($capacidades->pode($pessoas['MOD']->id, 'gestao_designacoes', $meio));

        $this->assertTrue($capacidades->pode($pessoas['RSG-SUP']->id, 'substituicao_rsg', $meio));
        $this->assertFalse($capacidades->pode($pessoas['RSG-SUP']->id, 'gestao_pessoas', $meio));

        $this->assertTrue($capacidades->pode($pessoas['RSG']->id, 'kit_ingresso', $meio) === false);
        $this->assertTrue($capacidades->pode((int) $gestor->pessoa_id, 'gestao_pessoas'));
        $this->assertFalse($capacidades->pode((int) $gestor->pessoa_id, 'tesouraria'));
        $this->assertFalse($capacidades->pode((int) $gestor->pessoa_id, 'kit_ingresso'));

        $semEncargo = $this->pessoa('Pessoa Sem Cargo');
        foreach (array_keys(Capacidades::MATRIZ) as $capacidade) {
            $this->assertFalse($capacidades->pode($semEncargo->id, $capacidade, $meio));
        }
    }

    public function test_pessoa_inativa_nao_recebe_capacidade(): void
    {
        $gestor = $this->gestor();
        $titular = $this->pessoa('Pessoa Desligada');
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($titular, 'TR', [
            'inicio' => '2026-12-01',
            'termino' => '2027-12-31',
        ]))->assertRedirect();

        $capacidades = app(Capacidades::class);
        $meio = CarbonImmutable::parse('2027-06-15 12:00', 'America/Bahia');
        $this->assertTrue($capacidades->pode($titular->id, 'tesouraria', $meio));

        $titular->update(['ativo' => false]);
        $this->assertFalse($capacidades->pode($titular->id, 'tesouraria', $meio));
    }

    public function test_titular_historico_sem_conta_pode_ser_designado(): void
    {
        $gestor = $this->gestor();
        $historica = $this->pessoa('Pessoa Sem Conta');
        $this->assertNull($historica->usuario);

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($historica, 'RSG'))->assertRedirect();
        $designacao = DesignacaoServico::query()->where('pessoa_id', $historica->id)->firstOrFail();
        $this->actingAs($gestor)->get('/admin/designacoes/'.$designacao->id)->assertOk()->assertSee('Pessoa Sem Conta');
    }

    public function test_d4_nao_acumula_dois_encargos_da_mesa_mas_permite_mesa_com_moderacao_e_varios_dias(): void
    {
        $gestor = $this->gestor();
        $pessoa = $this->pessoa('Pessoa D4');

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($pessoa, 'TR', [
            'inicio' => '2027-01-01',
            'termino' => '2027-12-31',
        ]))->assertRedirect();

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($pessoa, 'CKI', [
            'inicio' => '2027-02-01',
            'termino' => '2027-11-30',
        ]))->assertSessionHasErrors('inicio');
        $this->assertSame(1, DesignacaoServico::query()->where('pessoa_id', $pessoa->id)->count());

        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($pessoa, 'MOD', [
            'inicio' => '2027-01-01',
            'termino' => '2027-06-30',
        ]))->assertRedirect();
        $this->actingAs($gestor)->post('/admin/designacoes', $this->payload($pessoa, 'MOD', [
            'inicio' => '2027-07-01',
            'termino' => '2027-12-31',
        ]))->assertRedirect();

        $this->assertSame(3, DesignacaoServico::query()->where('pessoa_id', $pessoa->id)->count());
        $this->assertTrue(app(Capacidades::class)->pode($pessoa->id, 'moderacao', CarbonImmutable::parse('2027-08-01 12:00', 'America/Bahia')));
        $this->assertTrue(app(Capacidades::class)->pode($pessoa->id, 'tesouraria', CarbonImmutable::parse('2027-08-01 12:00', 'America/Bahia')));
    }
}
