<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\EnviarEmail;
use App\Funcionalidades\Identidade\Capacidades;
use App\Mail\CredencialInicialMail;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class GerirContaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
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

    private function conta(Pessoa $pessoa, string $email = 'conta@example.invalid', string $senha = 'uma-senha-segura', bool $ativo = true): Usuario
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
        $pessoa = $this->pessoa('Gestor de Contas');
        $usuario = $this->conta($pessoa, 'gestor-contas-'.Str::random(4).'@example.invalid');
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

    public function test_anonimo_e_sem_encargo_sao_negados_com_evento_sanitizado(): void
    {
        $this->get('/admin/contas')->assertRedirect(route('entrar.form'));

        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum@example.invalid');
        $this->actingAs($comum)->get('/admin/contas')->assertForbidden();
        $this->actingAs($comum)->post('/admin/contas', [
            'pessoa_id' => $comum->pessoa_id,
            'email' => 'outro@example.invalid',
            'password' => 'uma-senha-exemplo',
            'password_confirmation' => 'uma-senha-exemplo',
        ])->assertForbidden();

        $this->assertDatabaseHas('auditorias', ['acao' => 'conta.acesso.negado', 'usuario_id' => $comum->id]);
        $this->assertSame(1, Usuario::query()->where('pessoa_id', $comum->pessoa_id)->count());
    }

    public function test_gestor_cria_conta_vinculada_sem_poderes_e_sem_segredo_na_trilha(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->pessoa('Pessoa Sem Conta');

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'Pessoa.SemConta@Example.Invalid',
        ])->assertRedirect();

        $conta = Usuario::query()->where('pessoa_id', $alvo->id)->firstOrFail();
        $this->assertTrue($conta->ativo);
        $this->assertFalse($conta->pendente_ativacao);
        $this->assertSame('pessoa.semconta@example.invalid', $conta->email);
        $this->assertSame(1, $conta->versao_autenticacao);

        $senhaEnviada = null;
        Mail::assertSent(CredencialInicialMail::class, function (CredencialInicialMail $mail) use (&$senhaEnviada): bool {
            $senhaEnviada = $mail->senhaInicial;

            return $mail->email === 'pessoa.semconta@example.invalid';
        });
        $this->assertIsString($senhaEnviada);
        $this->assertGreaterThanOrEqual(12, mb_strlen($senhaEnviada));
        $this->assertLessThanOrEqual(72, strlen($senhaEnviada));
        $this->assertTrue(Hash::check($senhaEnviada, $conta->password));
        $this->assertStringContainsString($senhaEnviada, (new CredencialInicialMail('Pessoa Sem Conta', 'pessoa.semconta@example.invalid', $senhaEnviada))->render());

        $auditoria = Auditoria::query()->where('acao', 'conta.criada')->firstOrFail();
        $json = (string) json_encode($auditoria->toArray());
        $this->assertStringNotContainsString($senhaEnviada, $json);
        $this->assertStringNotContainsString('pessoa.semconta@example.invalid', $json);
        $this->assertStringNotContainsString('$2y$', $json);

        $capacidades = app(Capacidades::class);
        $this->assertFalse($capacidades->temEncargoVigente($alvo->id, 'CG'));
        $this->assertFalse($capacidades->temEncargoVigente($alvo->id, 'SG'));
    }

    public function test_pessoa_com_conta_nao_e_duplicada_e_email_repetido_e_recusado(): void
    {
        $gestor = $this->gestor();
        $comConta = $this->pessoa('Pessoa Com Conta');
        $existente = $this->conta($comConta, 'ocupado@example.invalid');

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $comConta->id,
            'email' => 'novo@example.invalid',
        ])->assertSessionHasErrors('email');
        $this->assertSame(1, Usuario::query()->where('pessoa_id', $comConta->id)->count());
        $this->assertSame('ocupado@example.invalid', $existente->fresh()->email);

        $semConta = $this->pessoa('Pessoa Sem Conta');
        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $semConta->id,
            'email' => 'OCUPADO@example.invalid',
        ])->assertSessionHasErrors('email');
        $this->assertSame(0, Usuario::query()->where('pessoa_id', $semConta->id)->count());
        $this->assertSame(2, Usuario::query()->count());
    }

    public function test_validacoes_de_email_senha_proibida_e_payload_adulterado(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->pessoa('Pessoa Validacao');

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'invalido',
        ])->assertSessionHasErrors('email');

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'valida@example.invalid',
            'password' => 'uma-senha-inicial-boa',
            'password_confirmation' => 'uma-senha-inicial-boa',
        ])->assertSessionHasErrors(['password', 'password_confirmation']);
        $this->assertSame(0, Usuario::query()->where('pessoa_id', $alvo->id)->count());

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'valida@example.invalid',
            'papel' => 'CG',
        ])->assertSessionHasErrors('papel');
        $this->assertSame(0, Usuario::query()->where('pessoa_id', $alvo->id)->count());

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'valida@example.invalid',
        ])->assertRedirect();
        $this->assertSame(1, Usuario::query()->where('pessoa_id', $alvo->id)->count());
    }

    public function test_desativacao_exige_motivo_e_revisao_e_invalida_sessoes(): void
    {
        $gestor = $this->gestor();
        $pessoa = $this->pessoa('Pessoa Desativada');
        $conta = $this->conta($pessoa, 'desativada@example.invalid');
        $conta->forceFill(['remember_token' => 'token-dormente'])->save();

        $this->actingAs($gestor)->patch('/admin/contas/'.$conta->id.'/atividade', [
            'ativo' => '0',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');
        $this->assertTrue($conta->fresh()->ativo);

        $this->actingAs($gestor)->patch('/admin/contas/'.$conta->id.'/atividade', [
            'ativo' => '0',
            'motivo' => 'Fim do serviço',
            'revisao' => 1,
        ])->assertRedirect();

        $conta->refresh();
        $this->assertFalse($conta->ativo);
        $this->assertSame(2, $conta->revisao);
        $this->assertSame(2, $conta->versao_autenticacao);
        $this->assertNull($conta->remember_token);

        $this->actingAs($conta)->withSession(['auth_versao' => 1])->get('/admin')
            ->assertRedirect(route('entrar.form'));
        $this->assertGuest();

        // Reativação não restaura a sessão antiga nem token anterior.
        $this->actingAs($gestor)->patch('/admin/contas/'.$conta->id.'/atividade', [
            'ativo' => '1',
            'revisao' => 2,
        ])->assertRedirect();
        $conta->refresh();
        $this->assertTrue($conta->ativo);
        $this->assertSame(3, $conta->versao_autenticacao);

        $this->actingAs($conta)->withSession(['auth_versao' => 1])->get('/admin')
            ->assertRedirect(route('entrar.form'));

        $this->post('/entrar', ['email' => 'desativada@example.invalid', 'password' => 'uma-senha-segura'])
            ->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
    }

    public function test_ativar_conta_de_pessoa_inativa_e_recusado(): void
    {
        $gestor = $this->gestor();
        $pessoa = $this->pessoa('Pessoa Inativa', false);
        $conta = $this->conta($pessoa, 'inativa@example.invalid', 'uma-senha-segura', false);

        $this->actingAs($gestor)->patch('/admin/contas/'.$conta->id.'/atividade', [
            'ativo' => '1',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');

        $this->assertFalse($conta->fresh()->ativo);
        $this->assertSame(1, $conta->fresh()->revisao);
    }

    public function test_autodesativacao_exige_confirmacao_de_perda(): void
    {
        $gestor = $this->gestor();

        $this->actingAs($gestor)->patch('/admin/contas/'.$gestor->id.'/atividade', [
            'ativo' => '0',
            'motivo' => 'Saída',
            'revisao' => 1,
        ])->assertSessionHasErrors('revisao');
        $this->assertTrue($gestor->fresh()->ativo);

        $this->actingAs($gestor)->patch('/admin/contas/'.$gestor->id.'/atividade', [
            'ativo' => '0',
            'motivo' => 'Saída',
            'revisao' => 1,
            'confirmo_perda' => '1',
        ])->assertRedirect();
        $this->assertFalse($gestor->fresh()->ativo);
    }

    public function test_criacao_de_conta_permanece_indisponivel_sem_decisao_d3(): void
    {
        config(['identidade.contas_habilitadas' => false]);
        $gestor = $this->gestor();
        $alvo = $this->pessoa('Pessoa D3');

        $this->actingAs($gestor)->get('/admin/contas?q='.urlencode('Pessoa D3'))
            ->assertOk()->assertSee('Criação de conta desabilitada por configuração operacional')->assertDontSee('Criar conta para esta pessoa');

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'd3@example.invalid',
        ])->assertStatus(503);
        $this->assertSame(0, Usuario::query()->where('pessoa_id', $alvo->id)->count());
    }

    public function test_conta_sem_mandato_entra_e_sai_com_trilha(): void
    {
        $pessoa = $this->pessoa('Pessoa Sem Mandato');
        $this->conta($pessoa, 'semmandato@example.invalid');

        $this->post('/entrar', ['email' => 'semmandato@example.invalid', 'password' => 'uma-senha-segura'])
            ->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertDontSee('Contas pessoais');
        $this->post('/sair')->assertRedirect('/');

        $this->assertDatabaseHas('auditorias', ['acao' => 'autenticacao.login.aceito']);
        $this->assertDatabaseHas('auditorias', ['acao' => 'autenticacao.logout']);
    }

    public function test_login_recusado_apos_desativacao(): void
    {
        $gestor = $this->gestor();
        $pessoa = $this->pessoa('Pessoa Bloqueada');
        $conta = $this->conta($pessoa, 'bloqueada@example.invalid');
        DB::table('usuarios')->where('id', $conta->id)->update(['ativo' => false]);

        $this->post('/entrar', ['email' => 'bloqueada@example.invalid', 'password' => 'uma-senha-segura'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_falha_de_email_deixa_conta_pendente_e_reenvio_ativa(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->pessoa('Pessoa Pendente');
        $this->app->instance(EnviarEmail::class, new class extends EnviarEmail
        {
            public function enviar(string $destinatario, Mailable $mensagem): void
            {
                throw new \RuntimeException('smtp indisponível');
            }
        });

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'pendente@example.invalid',
        ])->assertRedirect()->assertSessionHas('aviso');

        $conta = Usuario::query()->where('pessoa_id', $alvo->id)->firstOrFail();
        $this->assertFalse($conta->ativo);
        $this->assertTrue($conta->pendente_ativacao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'conta.email.falhou']);

        $this->app->forgetInstance(EnviarEmail::class);
        $this->actingAs($gestor)->post('/admin/contas/'.$conta->id.'/reenviar')->assertRedirect();

        $conta->refresh();
        $this->assertTrue($conta->ativo);
        $this->assertFalse($conta->pendente_ativacao);
        Mail::assertSent(CredencialInicialMail::class, fn (CredencialInicialMail $mail): bool => $mail->email === 'pendente@example.invalid');
    }

    public function test_conta_pendente_nao_reativa_por_atividade_nem_loga_antes_da_entrega(): void
    {
        $gestor = $this->gestor();
        $pessoa = $this->pessoa('Pessoa Pendente Atividade');
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'pendente-atividade@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => false,
            'pendente_ativacao' => true,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 2])->save();
        $this->actingAs($gestor)->patch('/admin/contas/'.$conta->id.'/atividade', [
            'ativo' => '1', 'revisao' => 2, 'motivo' => null,
        ])->assertSessionHasErrors('revisao');
        $this->assertFalse($conta->fresh()->ativo);
        $this->assertTrue($conta->fresh()->pendente_ativacao);

        // Defesa em profundidade: mesmo forçando ativo=true, login e middleware recusam pendente.
        $conta->forceFill(['ativo' => true])->save();
        Auth::logout();
        $this->flushSession();
        $this->post('/entrar', ['email' => $conta->email, 'password' => 'uma-senha-segura'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_credencial_supersedida_nao_ativa_conta(): void
    {
        $gestor = $this->gestor();
        $alvo = $this->pessoa('Pessoa Credencial Disputada');
        $this->app->instance(EnviarEmail::class, new class extends EnviarEmail
        {
            public function enviar(string $destinatario, Mailable $mensagem): void
            {
                $conta = Usuario::query()->where('email', $destinatario)->firstOrFail();
                $conta->forceFill([
                    'password' => 'outra-senha-que-nao-foi-enviada',
                    'revisao' => (int) $conta->revisao + 1,
                ])->save();
            }
        });

        $this->actingAs($gestor)->post('/admin/contas', [
            'pessoa_id' => $alvo->id,
            'email' => 'disputada@example.invalid',
        ])->assertRedirect()->assertSessionHas('aviso');

        $conta = Usuario::query()->where('pessoa_id', $alvo->id)->firstOrFail();
        $this->assertFalse($conta->ativo);
        $this->assertTrue($conta->pendente_ativacao);
        $this->assertSame(2, (int) $conta->revisao);
    }
}
