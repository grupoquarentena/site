<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RecuperarSenha;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class RecuperarSenhaPostgresTest extends TestCase
{
    use ExigePostgres;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identidade.contas_habilitadas' => true]);
    }

    /** @return array{0: Usuario, 1: Usuario} */
    private function cenario(): array
    {
        $pessoaGestor = new Pessoa;
        $pessoaGestor->nome_exibicao = 'Gestor Rec PG';
        $pessoaGestor->ativo = true;
        $pessoaGestor->revisao = 1;
        $pessoaGestor->save();
        $gestor = Usuario::query()->create([
            'pessoa_id' => $pessoaGestor->id,
            'email' => 'gestor-rec-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $gestor->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $encargo = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoaGestor->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = 'Pessoa Rec PG';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $alvo = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'alvo-rec-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $alvo->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return [$gestor, $alvo];
    }

    public function test_segunda_redefinicao_com_revisao_obsoleta_conflita(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$gestor, $alvo] = $this->cenario();
        $servico = app(RecuperarSenha::class);
        $servico->redefinir($alvo->id, 'nova-senha-bem-forte', 'Motivo A', true, 1, $gestor);

        try {
            $servico->redefinir($alvo->id, 'outra-senha-bem-forte', 'Motivo B', true, 1, $gestor);
            $this->fail('Revisão obsoleta deveria conflitar.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }

        $alvo->refresh();
        $this->assertTrue(Hash::check('nova-senha-bem-forte', $alvo->password));
        $this->assertSame(2, $alvo->revisao);
        $this->assertSame(2, $alvo->versao_autenticacao);
        $this->assertSame(1, Auditoria::query()->where('acao', 'senha.redefinida')->count());
    }

    public function test_falha_de_trilha_reverte_hash_versao_e_tokens(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$gestor, $alvo] = $this->cenario();
        DB::table('password_reset_tokens')->insert(['email' => $alvo->email, 'token' => 'hash', 'created_at' => now()]);

        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'senha.redefinida') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });

        try {
            app(RecuperarSenha::class)->redefinir($alvo->id, 'nova-senha-bem-forte', 'Motivo', true, 1, $gestor);
            $this->fail('Falha de trilha deveria reverter a redefinição.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $alvo->refresh();
        $this->assertTrue(Hash::check('uma-senha-segura', $alvo->password));
        $this->assertSame(1, $alvo->revisao);
        $this->assertSame(1, $alvo->versao_autenticacao);
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', $alvo->email)->count());
    }
}
