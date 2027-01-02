<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\EnviarEmail;
use App\Funcionalidades\Identidade\InvalidarAutenticacao;
use App\Mail\RecuperacaoSenhaMail;
use App\Models\Auditoria;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecuperacaoEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'identidade.recuperacao_email_habilitada' => true,
            'identidade.recuperacao_ttl_minutos' => 60,
            'identidade.recuperacao_max_tentativas' => 5,
            'identidade.recuperacao_max_solicitacoes' => 3,
            'identidade.recuperacao_janela_minutos' => 60,
        ]);
    }

    private function conta(string $email = 'pessoa@example.invalid', bool $ativo = true): Usuario
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = 'Pessoa Recuperação';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => 'uma-senha-segura',
            'ativo' => $ativo,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    /** @return array{0: string, 1: string} */
    private function capturarLink(): array
    {
        $link = '';
        Mail::assertSent(RecuperacaoSenhaMail::class, function (RecuperacaoSenhaMail $mail) use (&$link): bool {
            $link = $mail->link;

            return true;
        });
        $partes = parse_url($link);
        $segmentos = explode('/', trim((string) ($partes['path'] ?? ''), '/'));
        parse_str($partes['query'] ?? '', $query);

        return [(string) end($segmentos), (string) ($query['email'] ?? '')];
    }

    public function test_solicitar_envia_link_uso_unico_e_rotaciona_token(): void
    {
        $conta = $this->conta();

        $this->post('/recuperar-senha', ['email' => 'PESSOA@example.invalid'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Se o e-mail estiver cadastrado em uma conta ativa, enviaremos as instruções para redefinir a senha.');
        [$token1, $email1] = $this->capturarLink();
        $this->assertSame('pessoa@example.invalid', $email1);
        $this->assertNotSame('', $token1);
        $registro = DB::table('password_reset_tokens')->where('email', $email1)->first();
        $this->assertNotNull($registro);
        $this->assertNotSame($token1, $registro->token);
        $this->assertSame(hash('sha256', $token1), $registro->token);

        // Nova solicitação revoga/rotaciona o token anterior.
        $this->post('/recuperar-senha', ['email' => 'pessoa@example.invalid'])->assertRedirect();
        $links = [];
        Mail::assertSent(RecuperacaoSenhaMail::class, function (RecuperacaoSenhaMail $mail) use (&$links): bool {
            $links[] = $mail->link;

            return true;
        });
        $this->assertCount(2, $links);
        $partes2 = parse_url($links[1]);
        $segmentos2 = explode('/', trim((string) ($partes2['path'] ?? ''), '/'));
        parse_str((string) ($partes2['query'] ?? ''), $q2);
        [$token2, $email2] = [(string) end($segmentos2), (string) $q2['email']];

        $this->post('/redefinir-senha', [
            'email' => $email2,
            'token' => $token1,
            'password' => 'nova-senha-bem-forte',
            'password_confirmation' => 'nova-senha-bem-forte',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('uma-senha-segura', $conta->fresh()->password));

        $this->post('/redefinir-senha', [
            'email' => $email2,
            'token' => $token2,
            'password' => 'nova-senha-bem-forte',
            'password_confirmation' => 'nova-senha-bem-forte',
        ])->assertRedirect(route('entrar.form'));
        $conta->refresh();
        $this->assertTrue(Hash::check('nova-senha-bem-forte', $conta->password));
        $this->assertSame(2, $conta->versao_autenticacao);
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $email2)->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'senha.redefinida_email']);
        $auditoria = Auditoria::query()->where('acao', 'senha.redefinida_email')->firstOrFail();
        $this->assertStringNotContainsString('nova-senha-bem-forte', json_encode($auditoria->toArray()));
        $this->assertStringNotContainsString('pessoa@example.invalid', json_encode($auditoria->toArray()));

        // Reuso do token consumido é negado.
        $this->post('/redefinir-senha', [
            'email' => $email2,
            'token' => $token2,
            'password' => 'outra-senha-bem-forte',
            'password_confirmation' => 'outra-senha-bem-forte',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('nova-senha-bem-forte', $conta->fresh()->password));

        $this->post('/entrar', ['email' => 'pessoa@example.invalid', 'password' => 'nova-senha-bem-forte'])->assertRedirect('/admin');
    }

    public function test_token_expira_e_tentativas_esgotadas_sao_negadas(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC'));
        $conta = $this->conta('expira@example.invalid');
        config(['identidade.recuperacao_ttl_minutos' => 1]);
        $this->post('/recuperar-senha', ['email' => 'expira@example.invalid'])->assertRedirect();
        [$token, $email] = $this->capturarLink();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:02:00', 'UTC'));
        $this->post('/redefinir-senha', [
            'email' => $email,
            'token' => $token,
            'password' => 'nova-senha-bem-forte',
            'password_confirmation' => 'nova-senha-bem-forte',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('uma-senha-segura', $conta->fresh()->password));

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:03:00', 'UTC'));
        config(['identidade.recuperacao_max_tentativas' => 2]);
        $this->post('/recuperar-senha', ['email' => 'expira@example.invalid'])->assertRedirect();
        $links = [];
        Mail::assertSent(RecuperacaoSenhaMail::class, function (RecuperacaoSenhaMail $mail) use (&$links): bool {
            $links[] = $mail->link;

            return true;
        });
        $ultimo = parse_url((string) end($links));
        $segmentos = explode('/', trim((string) ($ultimo['path'] ?? ''), '/'));
        parse_str((string) ($ultimo['query'] ?? ''), $q);
        $q['token'] = (string) end($segmentos);
        for ($i = 0; $i < 2; $i++) {
            $this->post('/redefinir-senha', [
                'email' => (string) $q['email'],
                'token' => 'token-errado-'.$i,
                'password' => 'nova-senha-bem-forte',
                'password_confirmation' => 'nova-senha-bem-forte',
            ])->assertSessionHasErrors('password');
        }
        $this->assertSame(2, (int) DB::table('password_reset_tokens')->where('email', 'expira@example.invalid')->value('tentativas'));

        $this->post('/redefinir-senha', [
            'email' => (string) $q['email'],
            'token' => (string) $q['token'],
            'password' => 'nova-senha-bem-forte',
            'password_confirmation' => 'nova-senha-bem-forte',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('uma-senha-segura', $conta->fresh()->password));
        CarbonImmutable::setTestNow();
    }

    public function test_email_desconhecido_ou_conta_inativa_tem_resposta_generica(): void
    {
        $this->conta('inativa@example.invalid', false);
        $this->post('/recuperar-senha', ['email' => 'ninguem@example.invalid'])->assertRedirect()->assertSessionHas('status');
        $this->post('/recuperar-senha', ['email' => 'inativa@example.invalid'])->assertRedirect()->assertSessionHas('status');
        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_limite_de_solicitacoes_e_controlado(): void
    {
        $this->conta('limite@example.invalid');
        config(['identidade.recuperacao_max_solicitacoes' => 1, 'identidade.recuperacao_janela_minutos' => 60]);
        $this->post('/recuperar-senha', ['email' => 'limite@example.invalid'])->assertRedirect();
        $this->post('/recuperar-senha', ['email' => 'limite@example.invalid'])->assertRedirect();
        $enviados = 0;
        Mail::assertSent(RecuperacaoSenhaMail::class, function () use (&$enviados): bool {
            $enviados++;

            return true;
        });
        $this->assertSame(1, $enviados);
    }

    public function test_falha_de_email_remove_token_e_audita_sanitizado(): void
    {
        $this->conta('falha@example.invalid');
        $this->app->instance(EnviarEmail::class, new class extends EnviarEmail
        {
            public function enviar(string $destinatario, Mailable $mensagem): void
            {
                throw new \RuntimeException('smtp fora');
            }
        });
        $this->post('/recuperar-senha', ['email' => 'falha@example.invalid'])->assertRedirect();
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'falha@example.invalid')->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'recuperacao.email.falhou']);
    }

    public function test_config_desabilitada_e_negada_sem_token(): void
    {
        config(['identidade.recuperacao_email_habilitada' => false]);
        $this->get('/recuperar-senha')->assertOk()->assertSee('indisponível por configuração operacional');
        $this->post('/recuperar-senha', ['email' => 'any@example.invalid'])->assertSessionHasErrors('email');
        $this->post('/redefinir-senha', [
            'email' => 'any@example.invalid',
            'token' => 'x',
            'password' => 'nova-senha-bem-forte',
            'password_confirmation' => 'nova-senha-bem-forte',
        ])->assertStatus(503);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_desativacao_revoga_tokens_de_recuperacao_na_mesma_transacao(): void
    {
        $conta = $this->conta('revoga@example.invalid');
        $this->post('/recuperar-senha', ['email' => 'revoga@example.invalid'])->assertRedirect();
        [$token, $email] = $this->capturarLink();
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', $email)->count());

        app(InvalidarAutenticacao::class)->invalidarDaPessoa((int) $conta->pessoa_id);
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $email)->count());

        $this->post('/redefinir-senha', [
            'email' => $email,
            'token' => $token,
            'password' => 'nova-senha-bem-forte',
            'password_confirmation' => 'nova-senha-bem-forte',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('uma-senha-segura', $conta->fresh()->password));
    }
}
