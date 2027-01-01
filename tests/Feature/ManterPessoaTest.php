<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ManterPessoa;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManterPessoaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function pessoa(string $nome, ?string $telefone = null, ?string $email = null): Pessoa
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = $nome;
        $pessoa->telefone = $telefone;
        $pessoa->email = $email;
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();

        return $pessoa;
    }

    private function conta(Pessoa $pessoa, string $email = 'conta@example.invalid', string $senha = 'uma-senha-segura'): Usuario
    {
        return Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => $senha,
            'ativo' => true,
        ]);
    }

    private function gestor(?string $codigo = 'CG', ?\DateTimeInterface $inicio = null, ?\DateTimeInterface $termino = null): Usuario
    {
        $pessoa = $this->pessoa('Gestora '.$codigo);
        $usuario = $this->conta($pessoa, 'gestora-'.strtolower((string) $codigo).'-'.Str::random(4).'@example.invalid');
        $encargo = Encargo::query()->firstOrCreate(['codigo' => $codigo], [
            'nome' => $codigo === 'CG' ? 'Coordenador Geral' : 'Secretário Geral',
            'tipo' => 'mesa',
            'ativo' => true,
        ]);
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => $inicio ?? now()->subDay(),
            'termino' => $termino ?? now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $usuario;
    }

    private function tokenBusca(Usuario $gestor, string $termo): string
    {
        $html = (string) $this->actingAs($gestor)
            ->get('/admin/pessoas?q='.urlencode($termo).'&novo=1')
            ->getContent();
        preg_match('/name="busca_token" value="([^"]+)"/', $html, $m);

        return $m[1] ?? '';
    }

    public function test_anonimo_redirecionado_para_entrar(): void
    {
        $this->get('/admin/pessoas')->assertRedirect(route('entrar.form'));
    }

    public function test_busca_encontra_ignorando_acento_maiuscula_e_espacos_sem_expor_contatos(): void
    {
        $this->pessoa('João   da Silva', '71 99999-0000', 'joao@example.invalid');
        $this->actingAs($this->gestor())->get('/admin/pessoas?q='.urlencode('  JOAO DA SILVA '))
            ->assertOk()
            ->assertSee('João')
            ->assertSee('da Silva')
            ->assertDontSee('99999-0000')
            ->assertDontSee('joao@example.invalid');
    }

    public function test_busca_encontra_registro_anterior_com_nome_busca_nulo(): void
    {
        DB::table('pessoas')->insert([
            'nome_exibicao' => 'Maria Antiga',
            'nome_busca' => null,
            'ativo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->gestor())->get('/admin/pessoas?q=maria')
            ->assertOk()->assertSee('Maria Antiga');
    }

    public function test_sem_encargo_vigente_e_negado_e_gera_evento_sanitizado(): void
    {
        $pessoa = $this->pessoa('Alvo da busca');
        $usuario = $this->conta($pessoa, 'comum@example.invalid');
        $this->actingAs($usuario)->get('/admin/pessoas?q=alvo')->assertForbidden();

        $auditoria = Auditoria::query()->where('acao', 'pessoa.acesso.negado')->firstOrFail();
        $this->assertSame($usuario->id, $auditoria->usuario_id);
        $this->assertStringNotContainsString('alvo', (string) json_encode($auditoria->toArray()));
    }

    public function test_gestor_expirado_e_negado(): void
    {
        $expirado = $this->gestor('SG', now()->subDays(30), now()->subDay());
        $this->actingAs($expirado)->get('/admin/pessoas?q=x')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'pessoa.acesso.negado', 'usuario_id' => $expirado->id]);
    }

    public function test_cadastro_exige_confirmacao_da_busca_e_nao_cria_login(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->post('/admin/pessoas', [
            'nome_exibicao' => 'Nova Pessoa',
            'telefone' => '71 98888-7777',
            'email' => 'nova@example.invalid',
        ])->assertSessionHasErrors('busca_token');
        $this->assertDatabaseMissing('pessoas', ['nome_exibicao' => 'Nova Pessoa']);

        $token = $this->tokenBusca($gestor, 'nova');
        $this->assertNotSame('', $token);
        $this->actingAs($gestor)->post('/admin/pessoas', [
            'nome_exibicao' => 'Nova Pessoa',
            'telefone' => '71 98888-7777',
            'email' => 'nova@example.invalid',
            'termo_busca' => 'nova',
            'busca_token' => $token,
        ])->assertRedirect();

        $pessoa = Pessoa::query()->where('nome_exibicao', 'Nova Pessoa')->firstOrFail();
        $this->assertNull($pessoa->usuario);
        $this->assertSame('71 98888-7777', $pessoa->telefone);
        $raw = (array) DB::table('pessoas')->where('id', $pessoa->id)->first();
        $this->assertNotSame('71 98888-7777', $raw['telefone_cipher']);
        $this->assertNotSame('nova@example.invalid', $raw['email_cipher']);
        $this->assertDatabaseHas('auditorias', ['acao' => 'pessoa.criada', 'entidade_id' => (string) $pessoa->id]);
    }

    public function test_homonimos_distintos_podem_ser_cadastrados(): void
    {
        $this->pessoa('Ana Maria');
        $gestor = $this->gestor();
        $token = $this->tokenBusca($gestor, 'ana');
        $this->actingAs($gestor)->post('/admin/pessoas', [
            'nome_exibicao' => 'Ana Maria',
            'termo_busca' => 'ana',
            'busca_token' => $token,
        ])->assertRedirect();
        $this->assertSame(2, Pessoa::query()->where('nome_exibicao', 'Ana Maria')->count());
    }

    public function test_confirmacao_de_busca_e_de_uso_unico_e_invalida_se_surgir_semelhante(): void
    {
        $gestor = $this->gestor();
        $token = $this->tokenBusca($gestor, 'carla');
        $this->assertNotSame('', $token);

        $this->pessoa('Carla Nova');

        $this->actingAs($gestor)->post('/admin/pessoas', [
            'nome_exibicao' => 'Carla Nova',
            'busca_token' => $token,
        ])->assertSessionHasErrors('busca_token');
        $this->assertSame(1, Pessoa::query()->where('nome_exibicao', 'Carla Nova')->count());

        $this->actingAs($gestor)->post('/admin/pessoas', [
            'nome_exibicao' => 'Outra Pessoa',
            'busca_token' => 'token-forjado',
        ])->assertSessionHasErrors('busca_token');
    }

    public function test_sessao_sem_versao_de_autenticacao_e_derrubada(): void
    {
        $pessoa = $this->pessoa('Pessoa Sessao');
        $conta = $this->conta($pessoa, 'sessao@example.invalid');

        $this->actingAs($conta)->withSession(['auth_versao' => null])->get('/admin')
            ->assertRedirect(route('entrar.form'));
        $this->assertGuest();
    }

    public function test_servico_recusa_autoridade_revogada_sob_transacao(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->pessoa('Pessoa Alvo Revogacao');
        DB::table('designacoes_servico')->update(['termino' => now()->subDays(1)->utc()->format('Y-m-d H:i:s')]);

        $this->expectException(AuthorizationException::class);
        app(ManterPessoa::class)->editar($alvo->id, ['nome_exibicao' => 'Outro Nome'], 1, $gestor);
    }

    public function test_edicao_com_revisao_desatualizada_conflita(): void
    {
        $pessoa = $this->pessoa('Editável');
        $gestor = $this->gestor();

        $this->actingAs($gestor)->patch('/admin/pessoas/'.$pessoa->id, [
            'nome_exibicao' => 'Editável Um',
            'revisao' => 1,
        ])->assertRedirect();

        $this->actingAs($gestor)->patch('/admin/pessoas/'.$pessoa->id, [
            'nome_exibicao' => 'Editável Dois',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');

        $pessoa->refresh();
        $this->assertSame('Editável Um', $pessoa->nome_exibicao);
        $this->assertSame(2, $pessoa->revisao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'pessoa.actualizada', 'entidade_id' => (string) $pessoa->id]);
    }

    public function test_inativacao_exige_motivo_invalida_sessoes_e_reativacao_nao_as_reabre(): void
    {
        $alvo = $this->pessoa('Pessoa Alvo');
        $conta = $this->conta($alvo, 'alvo@example.invalid');
        $conta->forceFill(['remember_token' => 'token-dormente'])->save();
        $gestor = $this->gestor();

        $this->actingAs($gestor)->patch('/admin/pessoas/'.$alvo->id, [
            'ativo' => '0',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');
        $this->assertTrue($alvo->fresh()->ativo);

        $this->actingAs($gestor)->patch('/admin/pessoas/'.$alvo->id, [
            'ativo' => '0',
            'motivo' => 'Desligada do serviço',
            'revisao' => 1,
        ])->assertRedirect();

        $alvo->refresh();
        $this->assertFalse($alvo->ativo);
        $conta->refresh();
        $this->assertSame(2, $conta->versao_autenticacao);
        $this->assertNull($conta->remember_token);

        // Sessão dormente com versão antiga é derrubada.
        $this->actingAs($conta)->withSession(['auth_versao' => 1])->get('/admin')->assertRedirect(route('entrar.form'));
        $this->assertGuest();

        // Reativação não rearma a versão antiga.
        $this->actingAs($gestor)->patch('/admin/pessoas/'.$alvo->id, [
            'ativo' => '1',
            'revisao' => 2,
        ])->assertRedirect();
        $this->assertTrue($alvo->fresh()->ativo);
        $this->assertSame(2, $conta->fresh()->versao_autenticacao);

        $this->actingAs($conta)->withSession(['auth_versao' => 1])->get('/admin')->assertRedirect(route('entrar.form'));

        // Novo login grava a versão atual e a sessão passa a valer.
        $this->post('/entrar', ['email' => 'alvo@example.invalid', 'password' => 'uma-senha-segura'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
    }

    public function test_inativacao_da_propria_pessoa_exige_confirmacao_de_perda(): void
    {
        $gestor = $this->gestor();
        $pessoaId = $gestor->pessoa_id;

        $this->actingAs($gestor)->patch('/admin/pessoas/'.$pessoaId, [
            'ativo' => '0',
            'motivo' => 'Saída',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');
        $this->assertTrue(Pessoa::query()->findOrFail($pessoaId)->ativo);

        $this->actingAs($gestor)->patch('/admin/pessoas/'.$pessoaId, [
            'ativo' => '0',
            'motivo' => 'Saída',
            'revisao' => 1,
            'confirmo_perda' => '1',
        ])->assertRedirect();
        $this->assertFalse(Pessoa::query()->findOrFail($pessoaId)->ativo);
    }

    public function test_notas_restritas_nao_aparecem_nem_sao_aceitas_em_massa(): void
    {
        $pessoa = $this->pessoa('Pessoa Notas');
        $pessoa->notas_restritas = 'Anotação sigilosa XYZ';
        $pessoa->save();
        $gestor = $this->gestor();

        $this->actingAs($gestor)->get('/admin/pessoas/'.$pessoa->id)
            ->assertOk()->assertSee('Pessoa Notas')->assertDontSee('Anotação sigilosa XYZ');

        $this->actingAs($gestor)->patch('/admin/pessoas/'.$pessoa->id, [
            'nome_exibicao' => 'Pessoa Notas',
            'notas_restritas' => 'tentativa de escrita',
            'revisao' => 1,
        ])->assertSessionHasErrors('notas_restritas');
        $this->assertSame('Anotação sigilosa XYZ', $pessoa->fresh()->notas_restritas);
        $this->assertSame(1, $pessoa->fresh()->revisao);
    }

    public function test_leitura_de_contato_registra_evento_sem_valores(): void
    {
        $pessoa = $this->pessoa('Pessoa Contato', '71 97777-6666', 'contato@example.invalid');
        $gestor = $this->gestor();

        $this->actingAs($gestor)->get('/admin/pessoas/'.$pessoa->id)->assertOk()->assertSee('71 97777-6666');

        $auditoria = Auditoria::query()->where('acao', 'pessoa.contato.revelado')->firstOrFail();
        $json = (string) json_encode($auditoria->toArray());
        $this->assertSame($gestor->id, $auditoria->usuario_id);
        $this->assertStringNotContainsString('97777', $json);
        $this->assertStringNotContainsString('contato@example.invalid', $json);
    }

    public function test_falha_no_evento_de_leitura_impede_entrega_dos_contatos(): void
    {
        $pessoa = $this->pessoa('Pessoa Contato', '71 96666-5555');
        $gestor = $this->gestor();
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'pessoa.contato.revelado') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });

        $resposta = $this->actingAs($gestor)->get('/admin/pessoas/'.$pessoa->id);
        $resposta->assertStatus(503);
        $this->assertStringNotContainsString('96666-5555', (string) $resposta->getContent());
    }

    public function test_usuario_criar_fechado_apos_consumo_registra_recusa(): void
    {
        $this->seedInicializacaoConsumida();

        $this->artisan('usuario:criar', [
            'email' => 'tardio@example.invalid',
            '--nome' => 'Conta Tardia',
        ])
            ->assertExitCode(1);

        $this->assertDatabaseMissing('usuarios', ['email' => 'tardio@example.invalid']);
        $this->assertDatabaseHas('auditorias', ['acao' => 'usuario.criacao.recusada']);
    }

    private function seedInicializacaoConsumida(): void
    {
        $pessoa = $this->pessoa('Pessoa Base');
        $encargo = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        $designacao = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(10),
            'status' => 'ativo',
        ]);
        DB::table('auditorias')->insert([
            'ator_tipo' => 'usuario',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => 'console',
            'modulo' => 'identidade',
            'acao' => 'mesa.inicializada',
            'ocorrido_em' => now(),
        ]);
        $auditoriaId = (int) DB::table('auditorias')->max('id');
        DB::table('inicializacoes')->insert([
            'instalacao_id' => 'instalacao-teste',
            'singleton' => true,
            'prova_id' => 'prova-'.Str::random(8),
            'consumida_em' => now(),
            'operador_id' => $this->conta($pessoa, 'op-'.Str::random(4).'@example.invalid')->id,
            'beneficiario_id' => $pessoa->id,
            'designacao_id' => $designacao->id,
            'auditoria_id' => $auditoriaId,
            'aprovador' => 'Aprovador',
            'referencia' => 'REF-1',
            'digest' => str_repeat('a', 64),
        ]);
    }
}
