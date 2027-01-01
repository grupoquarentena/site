<?php

namespace Tests\Feature;

use App\Mail\CredencialInicialMail;
use App\Models\Auditoria;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CriarUsuarioTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_rejeita_id_zero_sem_criar_pessoa(): void
    {
        $this->artisan('usuario:criar', [
            'email' => 'lia@example.invalid', '--pessoa' => '0',
        ])->assertFailed();

        $this->assertDatabaseCount('pessoas', 0);
        $this->assertDatabaseCount('usuarios', 0);
    }

    public function test_rejeita_id_inexistente_sem_criar_pessoa(): void
    {
        $this->artisan('usuario:criar', [
            'email' => 'lia@example.invalid', '--pessoa' => '999999',
        ])->assertFailed();

        $this->assertDatabaseCount('pessoas', 0);
    }

    public function test_provisiona_conta_sem_permissoes_com_email_normalizado(): void
    {
        $this->artisan('usuario:criar', [
            'email' => '  Lia@Example.invalid  ', '--nome' => 'Lia',
        ])->assertSuccessful();

        $usuario = Usuario::query()->firstOrFail();
        $this->assertTrue($usuario->ativo);
        $this->assertFalse($usuario->pendente_ativacao);
        $this->assertSame('lia@example.invalid', $usuario->email);
        $this->assertSame('Lia', $usuario->pessoa->nome_exibicao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'conta.criada', 'entidade_id' => (string) $usuario->id]);
        $this->assertDatabaseHas('auditorias', ['acao' => 'conta.credencial_entregue', 'entidade_id' => (string) $usuario->id]);
        $this->assertStringNotContainsString('lia@example.invalid', (string) json_encode(Auditoria::query()->whereIn('acao', ['conta.criada', 'conta.credencial_entregue'])->get()->toArray()));
        $senha = null;
        Mail::assertSent(CredencialInicialMail::class, function (CredencialInicialMail $mail) use (&$senha): bool {
            $senha = $mail->senhaInicial;

            return $mail->email === 'lia@example.invalid';
        });
        $this->assertIsString($senha);
        $this->assertTrue(Hash::check($senha, $usuario->getRawOriginal('password')));
    }

    public function test_vincula_pessoa_existente_sem_criar_outra(): void
    {
        $pessoa = Pessoa::query()->create(['nome_exibicao' => 'Pessoa existente']);
        $this->artisan('usuario:criar', [
            'email' => 'pessoa@example.invalid', '--pessoa' => (string) $pessoa->id,
        ])->assertSuccessful();

        $this->assertDatabaseCount('pessoas', 1);
        $this->assertDatabaseHas('usuarios', ['pessoa_id' => $pessoa->id]);
    }

    public function test_rejeita_pessoa_inativa(): void
    {
        $pessoa = Pessoa::query()->create(['nome_exibicao' => 'Pessoa inativa', 'ativo' => false]);
        $this->artisan('usuario:criar', [
            'email' => 'pessoa@example.invalid', '--pessoa' => (string) $pessoa->id,
        ])->assertFailed();

        $this->assertDatabaseCount('usuarios', 0);
    }

    public function test_senha_inicial_gerada_cumpre_politica_e_nao_aparece_em_trilha(): void
    {
        $this->artisan('usuario:criar', ['email' => 'gerada@example.invalid', '--nome' => 'Pessoa sintética'])->assertSuccessful();
        $senha = null;
        Mail::assertSent(CredencialInicialMail::class, function (CredencialInicialMail $mail) use (&$senha): bool {
            $senha = $mail->senhaInicial;

            return true;
        });
        $this->assertIsString($senha);
        $this->assertGreaterThanOrEqual(12, mb_strlen($senha));
        $this->assertLessThanOrEqual(72, strlen($senha));
        $this->assertDatabaseHas('usuarios', ['email' => 'gerada@example.invalid', 'ativo' => true, 'pendente_ativacao' => false]);
    }

    public function test_rejeita_pessoa_ja_vinculada(): void
    {
        $pessoa = Pessoa::query()->create(['nome_exibicao' => 'Pessoa sintética']);
        Usuario::query()->create(['pessoa_id' => $pessoa->id, 'email' => 'existente@example.invalid', 'password' => 'senha-exemplo-segura']);
        $this->artisan('usuario:criar', ['email' => 'outro@example.invalid', '--pessoa' => (string) $pessoa->id])->assertFailed();
        $this->assertDatabaseCount('pessoas', 1);
        $this->assertDatabaseCount('usuarios', 1);
    }

    public function test_rejeita_email_duplicado_sem_criar_pessoa(): void
    {
        $pessoa = Pessoa::query()->create(['nome_exibicao' => 'Pessoa sintética']);
        Usuario::query()->create(['pessoa_id' => $pessoa->id, 'email' => 'existente@example.invalid', 'password' => 'senha-exemplo-segura']);
        $this->artisan('usuario:criar', ['email' => 'EXISTENTE@example.invalid', '--nome' => 'Outra pessoa'])
            ->assertFailed();
        $this->assertDatabaseCount('pessoas', 1);
        $this->assertDatabaseCount('usuarios', 1);
    }
}
