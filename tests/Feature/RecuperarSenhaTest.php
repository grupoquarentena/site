<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecuperarSenhaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['identidade.contas_habilitadas' => true]);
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

    private function conta(Pessoa $pessoa, string $email, string $senha = 'uma-senha-segura', bool $ativo = true): Usuario
    {
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => $senha,
            'ativo' => $ativo,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    private function gestor(): Usuario
    {
        $pessoa = $this->pessoa('Gestor Recuperacao');
        $usuario = $this->conta($pessoa, 'gestor-rec-'.Str::random(4).'@example.invalid');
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

    /** @param array<string, mixed> $extra */
    private function payload(Usuario $alvo, array $extra = []): array
    {
        return array_merge([
            'motivo' => 'Recuperação solicitada pela pessoa',
            'password' => 'nova-senha-bem-forte',
            'password_confirmation' => 'nova-senha-bem-forte',
            'confirmou_destinatario' => '1',
            'revisao' => 1,
        ], $extra);
    }

    public function test_anonimo_e_sem_encargo_sao_negados_com_evento(): void
    {
        $this->get('/admin/recuperacao/1')->assertRedirect(route('entrar.form'));

        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-rec@example.invalid');
        $alvo = $this->conta($this->pessoa('Alvo Comum'), 'alvo-comum@example.invalid');

        $this->actingAs($comum)->get('/admin/recuperacao/'.$alvo->id)->assertForbidden();
        $this->actingAs($comum)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo))->assertForbidden();

        $this->assertDatabaseHas('auditorias', ['acao' => 'recuperacao.acesso.negado', 'usuario_id' => $comum->id]);
        $this->assertTrue(Hash::check('uma-senha-segura', $alvo->fresh()->password));
    }

    public function test_gestor_redefine_senha_invalida_sessoes_e_tokens_e_audita_sem_segredo(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->conta($this->pessoa('Pessoa Alvo'), 'alvo-rec@example.invalid');
        $alvo->forceFill(['remember_token' => 'token-dormente'])->save();
        DB::table('password_reset_tokens')->insert(['email' => $alvo->email, 'token' => 'hash-qualquer', 'created_at' => now()]);

        $this->actingAs($gestor)->get('/admin/recuperacao/'.$alvo->id)
            ->assertOk()
            ->assertSee('Pessoa Alvo')
            ->assertDontSee('alvo-rec@example.invalid');

        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo))
            ->assertRedirect(route('admin.contas.index', ['q' => 'Pessoa Alvo']));

        $alvo->refresh();
        $this->assertTrue(Hash::check('nova-senha-bem-forte', $alvo->password));
        $this->assertFalse(Hash::check('uma-senha-segura', $alvo->password));
        $this->assertSame(2, $alvo->revisao);
        $this->assertSame(2, $alvo->versao_autenticacao);
        $this->assertNull($alvo->remember_token);
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $alvo->email)->count());

        $auditoria = Auditoria::query()->where('acao', 'senha.redefinida')->firstOrFail();
        $json = (string) json_encode($auditoria->toArray());
        $this->assertStringNotContainsString('nova-senha-bem-forte', $json);
        $this->assertStringNotContainsString('$2y$', $json);
        $this->assertStringNotContainsString('alvo-rec@example.invalid', $json);

        $capacidades = app(Capacidades::class);
        $this->assertFalse($capacidades->temEncargoVigente($alvo->pessoa_id, 'CG'));

        // Senha antiga falha; nova funciona.
        $this->post('/sair');
        $this->post('/entrar', ['email' => $alvo->email, 'password' => 'uma-senha-segura'])->assertSessionHasErrors('email');
        $this->post('/entrar', ['email' => $alvo->email, 'password' => 'nova-senha-bem-forte'])->assertRedirect('/admin');
    }

    public function test_negativas_por_motivo_confirmacao_senha_payload_e_alvo_inativo(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->conta($this->pessoa('Pessoa Neg'), 'neg@example.invalid');
        $inativo = $this->conta($this->pessoa('Pessoa Inativa'), 'inativa-rec@example.invalid', 'uma-senha-segura', false);

        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo, ['motivo' => '']))->assertSessionHasErrors('motivo');
        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo, ['confirmou_destinatario' => '0']))->assertSessionHasErrors('confirmou_destinatario');
        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo, ['password' => 'curta', 'password_confirmation' => 'curta']))->assertSessionHasErrors('password');
        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo, ['password' => str_repeat('a', 73), 'password_confirmation' => str_repeat('a', 73)]))->assertSessionHasErrors('password');
        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo, ['papel' => 'CG']))->assertSessionHasErrors('papel');
        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo, ['password' => 'uma-senha-segura', 'password_confirmation' => 'uma-senha-segura']))->assertSessionHasErrors('password');
        $multibyte = str_repeat('é', 40);
        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo, ['password' => $multibyte, 'password_confirmation' => $multibyte]))->assertSessionHasErrors('password');
        $this->actingAs($gestor)->post('/admin/recuperacao/'.$inativo->id, $this->payload($inativo))->assertSessionHasErrors('conta');

        $this->assertTrue(Hash::check('uma-senha-segura', $alvo->fresh()->password));
        $this->assertSame(1, $alvo->fresh()->versao_autenticacao);
        $this->assertTrue(Hash::check('uma-senha-segura', $inativo->fresh()->password));
        $this->assertSame(0, Auditoria::query()->where('acao', 'senha.redefinida')->count());
    }

    public function test_sessao_antiga_e_derrubada_e_revisao_desatualizada_conflita(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->conta($this->pessoa('Pessoa Sessao'), 'sessao-rec@example.invalid');

        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo))->assertRedirect();

        $alvo->refresh();
        $this->actingAs($alvo)->withSession(['auth_versao' => 1])->get('/admin')->assertRedirect(route('entrar.form'));
        $this->assertGuest();

        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo))->assertSessionHasErrors('revisao');
    }

    public function test_autorredefinicao_encerra_a_propria_sessao(): void
    {
        $gestor = $this->gestor();

        $this->actingAs($gestor)->post('/admin/recuperacao/'.$gestor->id, $this->payload($gestor))
            ->assertRedirect(route('entrar.form'));
        $this->assertGuest();

        $gestor->refresh();
        $this->assertTrue(Hash::check('nova-senha-bem-forte', $gestor->password));
        $this->assertSame(2, $gestor->versao_autenticacao);

        $this->post('/entrar', ['email' => $gestor->email, 'password' => 'uma-senha-segura'])->assertSessionHasErrors('email');
        $this->post('/entrar', ['email' => $gestor->email, 'password' => 'nova-senha-bem-forte'])->assertRedirect('/admin');
    }

    public function test_gate_d3_mantem_redefinicao_indisponivel_por_padrao(): void
    {
        config(['identidade.contas_habilitadas' => false]);
        $gestor = $this->gestor();
        $alvo = $this->conta($this->pessoa('Pessoa D3 Rec'), 'd3-rec@example.invalid');

        $this->actingAs($gestor)->get('/admin/recuperacao/'.$alvo->id)
            ->assertOk()->assertSee('Recuperação administrativa desabilitada por configuração operacional')->assertDontSee('Redefinir senha e invalidar sessões');

        $this->actingAs($gestor)->post('/admin/recuperacao/'.$alvo->id, $this->payload($alvo))->assertStatus(503);
        $this->assertTrue(Hash::check('uma-senha-segura', $alvo->fresh()->password));
        $this->assertSame(1, $alvo->fresh()->versao_autenticacao);
    }
}
