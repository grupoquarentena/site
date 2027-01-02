<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\ManterPessoa;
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

class ManterPessoaPostgresTest extends TestCase
{
    use ExigePostgres;

    private function cenario(): array
    {
        $gestora = new Pessoa;
        $gestora->nome_exibicao = 'Gestora';
        $gestora->ativo = true;
        $gestora->revisao = 1;
        $gestora->save();
        $conta = Usuario::query()->create([
            'pessoa_id' => $gestora->id,
            'email' => 'gestora@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $encargo = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create([
            'pessoa_id' => $gestora->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        $alvo = new Pessoa;
        $alvo->nome_exibicao = 'Pessoa Alvo';
        $alvo->telefone = '71 90000-0000';
        $alvo->ativo = true;
        $alvo->revisao = 1;
        $alvo->save();
        $contaAlvo = Usuario::query()->create([
            'pessoa_id' => $alvo->id,
            'email' => 'alvo@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);

        return [$conta, $alvo, $contaAlvo];
    }

    public function test_edicao_concorrente_com_mesma_revisao_conflita(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$conta, $alvo] = $this->cenario();
        $servico = app(ManterPessoa::class);

        $servico->editar($alvo->id, ['nome_exibicao' => 'Alvo Um'], 1, $conta);

        $this->expectException(ConflitoRevisaoException::class);
        try {
            $servico->editar($alvo->id, ['nome_exibicao' => 'Alvo Dois'], 1, $conta);
        } finally {
            $this->assertSame('Alvo Um', $alvo->fresh()->nome_exibicao);
            $this->assertSame(2, $alvo->fresh()->revisao);
        }
    }

    public function test_falha_de_trilha_reverte_inativacao_e_versao(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [$conta, $alvo, $contaAlvo] = $this->cenario();
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'pessoa.inativada') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });

        try {
            app(ManterPessoa::class)->editar($alvo->id, ['ativo' => false], 1, $conta, 'Motivo qualquer');
            $this->fail('Falha de trilha deveria reverter a inativação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $alvo->refresh();
        $this->assertTrue($alvo->ativo);
        $this->assertSame(1, $alvo->revisao);
        $this->assertSame(1, $contaAlvo->fresh()->versao_autenticacao);
    }

    public function test_checks_de_revisao_e_versao_sao_efetivos(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        [, $alvo, $contaAlvo] = $this->cenario();

        try {
            DB::table('pessoas')->where('id', $alvo->id)->update(['revisao' => 0]);
            $this->fail('revisao 0 deveria violar CHECK.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::table('usuarios')->where('id', $contaAlvo->id)->update(['versao_autenticacao' => 0]);
            $this->fail('versao_autenticacao 0 deveria violar CHECK.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
