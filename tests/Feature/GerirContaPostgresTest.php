<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\ContaConflitanteException;
use App\Funcionalidades\Identidade\GerirConta;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class GerirContaPostgresTest extends TestCase
{
    use ExigePostgres;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identidade.contas_habilitadas' => true]);
    }

    /** @return array{0: Usuario, 1: Pessoa} */
    private function cenario(): array
    {
        $pessoaGestor = new Pessoa;
        $pessoaGestor->nome_exibicao = 'Gestor PG';
        $pessoaGestor->ativo = true;
        $pessoaGestor->revisao = 1;
        $pessoaGestor->save();
        $gestor = Usuario::query()->create([
            'pessoa_id' => $pessoaGestor->id,
            'email' => 'gestor-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $encargo = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoaGestor->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        $alvo = new Pessoa;
        $alvo->nome_exibicao = 'Pessoa Alvo PG';
        $alvo->ativo = true;
        $alvo->revisao = 1;
        $alvo->save();

        return [$gestor, $alvo];
    }

    public function test_criacao_duplicada_e_email_case_insensitive_sao_recusados(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$gestor, $alvo] = $this->cenario();
        $servico = app(GerirConta::class);
        $servico->criar($alvo->id, 'unico@example.invalid', 'uma-senha-inicial-boa', $gestor);

        try {
            $servico->criar($alvo->id, 'outro@example.invalid', 'uma-senha-inicial-boa', $gestor);
            $this->fail('Duplicação por vínculo deveria ser recusada.');
        } catch (ContaConflitanteException) {
            $this->addToAssertionCount(1);
        }

        $outra = new Pessoa;
        $outra->nome_exibicao = 'Outra Pessoa';
        $outra->ativo = true;
        $outra->revisao = 1;
        $outra->save();

        try {
            $servico->criar($outra->id, 'UNICO@example.invalid', 'uma-senha-inicial-boa', $gestor);
            $this->fail('E-mail repetido (caixa diferente) deveria ser recusado.');
        } catch (ContaConflitanteException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(1, Usuario::query()->where('pessoa_id', $alvo->id)->count());
        $this->assertSame(0, Usuario::query()->where('pessoa_id', $outra->id)->count());
        $this->assertSame(1, Auditoria::query()->where('acao', 'conta.criada')->count());
    }

    public function test_disputa_de_atividade_por_revisao_tem_um_vencedor(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$gestor, $alvo] = $this->cenario();
        $conta = app(GerirConta::class)->criar($alvo->id, 'disputa@example.invalid', 'uma-senha-inicial-boa', $gestor);

        app(GerirConta::class)->alterarAtividade($conta->id, false, 1, 'Motivo A', $gestor);

        try {
            app(GerirConta::class)->alterarAtividade($conta->id, true, 1, null, $gestor);
            $this->fail('Segunda operação com revisão obsoleta deveria conflitar.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }

        $conta->refresh();
        $this->assertFalse($conta->ativo);
        $this->assertSame(2, $conta->revisao);
    }

    public function test_falha_de_trilha_reverte_criacao_e_desativacao(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$gestor, $alvo] = $this->cenario();
        $conta = app(GerirConta::class)->criar($alvo->id, 'trilha@example.invalid', 'uma-senha-inicial-boa', $gestor);

        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (in_array($dados['acao'] ?? null, ['conta.criada', 'conta.desativada'], true)) {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });

        $outra = new Pessoa;
        $outra->nome_exibicao = 'Pessoa Falha';
        $outra->ativo = true;
        $outra->revisao = 1;
        $outra->save();

        try {
            app(GerirConta::class)->criar($outra->id, 'falha@example.invalid', 'uma-senha-inicial-boa', $gestor);
            $this->fail('Falha de trilha deveria reverter a criação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, Usuario::query()->where('pessoa_id', $outra->id)->count());

        try {
            app(GerirConta::class)->alterarAtividade($conta->id, false, 1, 'Motivo', $gestor);
            $this->fail('Falha de trilha deveria reverter a desativação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $conta->refresh();
        $this->assertTrue($conta->ativo);
        $this->assertSame(1, $conta->revisao);
        $this->assertSame(1, $conta->versao_autenticacao);
    }

    public function test_indice_unico_de_email_case_insensitive_no_banco(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$gestor, $alvo] = $this->cenario();
        app(GerirConta::class)->criar($alvo->id, 'case@example.invalid', 'uma-senha-inicial-boa', $gestor);

        $outra = new Pessoa;
        $outra->nome_exibicao = 'Outra Case';
        $outra->ativo = true;
        $outra->revisao = 1;
        $outra->save();

        try {
            DB::table('usuarios')->insert([
                'pessoa_id' => $outra->id,
                'email' => 'CASE@example.invalid',
                'password' => bcrypt('uma-senha-inicial-boa'),
                'ativo' => true,
                'versao_autenticacao' => 1,
                'revisao' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Índice único de lower(email) deveria recusar duplicação por caixa.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
