<?php

namespace Tests\Feature;

use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManterEncargoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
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
        $pessoa = $this->pessoa('Gestor Encargos');
        $usuario = $this->conta($pessoa, 'gestor-enc-'.Str::random(4).'@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $usuario;
    }

    /** @param array<string, mixed> $extra */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'codigo' => 'APOIO',
            'nome' => 'Apoio Logístico',
            'tipo' => 'mesa',
            'responsabilidades' => "Organizar materiais\nApoiar eventos",
            'duracao_quantidade' => 1,
            'duracao_unidade' => 'ano',
            'decisao_ref' => 'DELIB-2026-001',
            'motivo' => 'Criação aprovada pela Mesa',
        ], $extra);
    }

    public function test_anonimo_e_sem_encargo_sao_negados_com_evento(): void
    {
        $this->get('/admin/encargos')->assertRedirect(route('entrar.form'));

        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-enc@example.invalid');
        $this->actingAs($comum)->get('/admin/encargos')->assertForbidden();
        $this->actingAs($comum)->post('/admin/encargos', $this->payload())->assertForbidden();

        $this->assertDatabaseHas('auditorias', ['acao' => 'encargo.acesso.negado', 'usuario_id' => $comum->id]);
        $this->assertDatabaseMissing('encargos', ['codigo' => 'APOIO']);
    }

    public function test_catalogo_inicial_tem_seis_cargos_e_moderacao_sem_duplicar(): void
    {
        $codigos = Encargo::query()->orderBy('codigo')->pluck('codigo')->all();
        $this->assertSame(['CG', 'CKI', 'MOD', 'RSG', 'RSG-SUP', 'SG', 'TR'], $codigos);
        $this->assertSame(1, Encargo::query()->where('codigo', 'CG')->count());

        $moderador = Encargo::query()->where('codigo', 'MOD')->firstOrFail();
        $this->assertSame('moderacao', $moderador->tipo);
        $this->assertSame(6, $moderador->duracao_quantidade);
        $this->assertSame('mes', $moderador->duracao_unidade);

        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $this->assertSame('mesa', $cg->tipo);
        $this->assertSame(1, $cg->duracao_quantidade);
        $this->assertSame('ano', $cg->duracao_unidade);
        $this->assertNotEmpty($cg->responsabilidades);
        // Nenhuma designação ou pessoa é semeada pelo catálogo.
        $this->assertSame(0, DesignacaoServico::query()->count());
    }

    public function test_gestor_cria_encargo_versionado_e_auditado(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/encargos', $this->payload())->assertRedirect(route('admin.encargos.index'));

        $encargo = Encargo::query()->where('codigo', 'APOIO')->firstOrFail();
        $this->assertSame('Apoio Logístico', $encargo->nome);
        $this->assertSame(['Organizar materiais', 'Apoiar eventos'], $encargo->responsabilidades);
        $this->assertSame(1, $encargo->revisao);
        $this->assertTrue($encargo->ativo);
        $this->assertDatabaseHas('auditorias', ['acao' => 'encargo.criado', 'entidade' => 'encargos', 'entidade_id' => (string) $encargo->id]);
    }

    public function test_criar_exige_decisao_tipo_valido_e_codigo_unico(): void
    {
        $gestor = $this->gestor();

        $this->actingAs($gestor)->post('/admin/encargos', $this->payload(['decisao_ref' => '']))->assertSessionHasErrors('decisao_ref');
        $this->actingAs($gestor)->post('/admin/encargos', $this->payload(['tipo' => 'financeiro']))->assertSessionHasErrors('tipo');
        $this->actingAs($gestor)->post('/admin/encargos', $this->payload(['codigo' => 'CG']))->assertSessionHasErrors('codigo');
        $this->actingAs($gestor)->post('/admin/encargos', $this->payload(['codigo' => 'OUTRO', 'nome' => 'Tesoureiro']))->assertSessionHasErrors('codigo');
        $this->actingAs($gestor)->post('/admin/encargos', $this->payload(['duracao_unidade' => 'dia']))->assertSessionHasErrors('duracao_unidade');
        $this->actingAs($gestor)->post('/admin/encargos', $this->payload(['papel' => 'CG']))->assertSessionHasErrors('papel');

        $this->assertDatabaseMissing('encargos', ['codigo' => 'OUTRO']);
        $this->assertDatabaseMissing('encargos', ['codigo' => 'APOIO']);
    }

    public function test_editar_versiona_com_decisao_e_conflito_por_revisao(): void
    {
        $gestor = $this->gestor();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();

        $this->actingAs($gestor)->patch('/admin/encargos/'.$cg->id, [
            'responsabilidades' => "Conduzir a Mesa\nRepresentar o grupo",
            'duracao_quantidade' => 1,
            'duracao_unidade' => 'ano',
            'decisao_ref' => 'DELIB-2026-002',
            'motivo' => 'Ajuste de texto',
            'revisao' => 1,
        ])->assertRedirect(route('admin.encargos.index'));

        $cg->refresh();
        $this->assertSame(2, $cg->revisao);
        $this->assertSame(['Conduzir a Mesa', 'Representar o grupo'], $cg->responsabilidades);
        $this->assertSame('DELIB-2026-002', $cg->decisao_ref);
        $this->assertDatabaseHas('auditorias', ['acao' => 'encargo.actualizado', 'entidade_id' => (string) $cg->id]);

        $this->actingAs($gestor)->patch('/admin/encargos/'.$cg->id, [
            'decisao_ref' => 'DELIB-2026-003',
            'motivo' => 'Teste',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');

        $this->actingAs($gestor)->patch('/admin/encargos/'.$cg->id, [
            'decisao_ref' => 'DELIB-2026-003',
            'motivo' => 'Teste',
            'revisao' => 2,
            'codigo' => 'XX',
        ])->assertSessionHasErrors('codigo');

        $this->actingAs($gestor)->patch('/admin/encargos/'.$cg->id, [
            'revisao' => 2,
        ])->assertSessionHasErrors(['decisao_ref', 'motivo']);

        $this->actingAs($gestor)->patch('/admin/encargos/'.$cg->id, [
            'decisao_ref' => 'DELIB-2026-003',
            'revisao' => 2,
        ])->assertSessionHasErrors('motivo');
    }

    public function test_inativacao_nega_encargo_em_uso_e_exige_confirmacao(): void
    {
        $gestor = $this->gestor(); // designação CG em uso
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();

        $this->actingAs($gestor)->patch('/admin/encargos/'.$cg->id, [
            'ativo' => '0',
            'decisao_ref' => 'DELIB-2026-004',
            'motivo' => 'Inativação teste',
            'confirmo_impacto' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('ativo');
        $this->assertTrue($cg->fresh()->ativo);
        $this->assertSame(1, $cg->fresh()->revisao);

        $semUso = Encargo::query()->create([
            'codigo' => 'TEMP',
            'nome' => 'Encargo Temporário',
            'tipo' => 'mesa',
            'ativo' => true,
            'responsabilidades' => ['Apoio temporário'],
            'duracao_quantidade' => 1,
            'duracao_unidade' => 'ano',
            'decisao_ref' => 'DELIB-2026-005',
        ]);
        $semUso->forceFill(['revisao' => 1])->save();

        $this->actingAs($gestor)->patch('/admin/encargos/'.$semUso->id, [
            'ativo' => '0',
            'decisao_ref' => 'DELIB-2026-006',
            'motivo' => 'Inativação teste',
            'revisao' => 1,
        ])->assertSessionHasErrors('confirmo_impacto');

        $this->actingAs($gestor)->patch('/admin/encargos/'.$semUso->id, [
            'ativo' => '0',
            'decisao_ref' => 'DELIB-2026-006',
            'motivo' => 'Inativação teste',
            'confirmo_impacto' => '1',
            'revisao' => 1,
        ])->assertRedirect(route('admin.encargos.index'));
        $this->assertFalse($semUso->fresh()->ativo);
        $this->assertSame(2, $semUso->fresh()->revisao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'encargo.inativado', 'entidade_id' => (string) $semUso->id]);
    }

    public function test_renomear_ou_criar_por_nome_nao_amplia_privilégio(): void
    {
        $gestor = $this->gestor();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();

        $this->actingAs($gestor)->patch('/admin/encargos/'.$cg->id, [
            'nome' => 'Nome Livre Qualquer',
            'decisao_ref' => 'DELIB-2026-007',
            'motivo' => 'Renomeação teste',
            'revisao' => 1,
        ])->assertRedirect();

        $this->actingAs($gestor)->post('/admin/encargos', $this->payload([
            'codigo' => 'FAKE',
            'nome' => 'Coordenador Geral Administrador',
            'tipo' => 'moderacao',
            'decisao_ref' => 'DELIB-2026-008',
        ]))->assertRedirect();

        $comum = $this->conta($this->pessoa('Pessoa Sem Poder'), 'sempoder-enc@example.invalid');
        $this->actingAs($comum)->get('/admin/encargos')->assertForbidden();
    }
}
