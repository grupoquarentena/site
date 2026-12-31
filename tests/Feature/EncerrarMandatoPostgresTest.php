<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\EncerrarMandato;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class EncerrarMandatoPostgresTest extends TestCase
{
    use ExigePostgres;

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
        $pessoa = $this->pessoa('Gestor Enc PG2');
        $u = $this->conta($pessoa, 'gestor-enc-pg2@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => now()->subDays(2),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $u;
    }

    private function designacaoAtiva(Pessoa $pessoa, string $codigo): DesignacaoServico
    {
        $encargo = Encargo::query()->where('codigo', $codigo)->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDays(2),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $d;
    }

    public function test_repeticao_conflito_e_rollback_de_trilha(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $servico = app(EncerrarMandato::class);
        $a = $this->designacaoAtiva($this->pessoa('Titular PG Enc A'), 'TR');

        $servico->encerrar($a->id, 'entregue', 'Renúncia', null, true, 1, $gestor);
        $repetida = $servico->encerrar($a->id, 'entregue', 'Renúncia', null, true, 1, $gestor);
        $this->assertSame('entregue', $repetida->status);
        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->count());

        try {
            $servico->encerrar($a->id, 'concluido', 'Divergente', null, true, 1, $gestor);
            $this->fail('Transição divergente deveria conflitar.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }

        $b = $this->designacaoAtiva($this->pessoa('Titular PG Enc B'), 'CKI');
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'mandato.encerrado') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });

        try {
            app(EncerrarMandato::class)->encerrar($b->id, 'entregue', 'Renúncia', null, true, 1, $gestor);
            $this->fail('Falha de trilha deveria reverter o encerramento.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $b->refresh();
        $this->assertSame('ativo', $b->status);
        $this->assertSame(1, $b->revisao);
        $this->assertTrue(app(Capacidades::class)->pode($b->pessoa_id, 'kit_ingresso'));
    }

    public function test_constraints_de_encerramento_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $d = $this->designacaoAtiva($this->pessoa('Titular PG Constraint'), 'TR');

        foreach ([
            ['status' => 'vago'],
            ['terminado_por_usuario_id' => 999999],
        ] as $tentativa) {
            try {
                DB::table('designacoes_servico')->where('id', $d->id)->update($tentativa);
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
