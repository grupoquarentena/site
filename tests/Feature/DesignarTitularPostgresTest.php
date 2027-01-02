<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\ConflitoDesignacaoException;
use App\Funcionalidades\Servico\DesignarTitular;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class DesignarTitularPostgresTest extends TestCase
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

    private function gestor(): Usuario
    {
        $pessoa = $this->pessoa('Gestor Des PG');
        $usuario = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'gestor-des-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $usuario->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => now()->subDays(2),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $usuario;
    }

    public function test_sobreposicao_negada_e_falha_de_trilha_reverte(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $servico = app(DesignarTitular::class);
        $tr = Encargo::query()->where('codigo', 'TR')->firstOrFail();
        $a = $this->pessoa('Titular PG A');
        $b = $this->pessoa('Titular PG B');

        $servico->criar([
            'pessoa_id' => $a->id,
            'encargo_id' => $tr->id,
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => 'Designação PG',
            'decisao_ref' => 'DELIB-PG-DES-1',
        ], $gestor);

        try {
            $servico->criar([
                'pessoa_id' => $b->id,
                'encargo_id' => $tr->id,
                'inicio' => '2027-01-01',
                'termino' => '2027-12-31',
                'motivo' => 'Sobreposição PG',
                'decisao_ref' => 'DELIB-PG-DES-2',
            ], $gestor);
            $this->fail('Sobreposição deveria ser negada.');
        } catch (ConflitoDesignacaoException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, DesignacaoServico::query()->where('encargo_id', $tr->id)->count());

        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'designacao.criada') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });

        $cki = Encargo::query()->where('codigo', 'CKI')->firstOrFail();
        try {
            app(DesignarTitular::class)->criar([
                'pessoa_id' => $b->id,
                'encargo_id' => $cki->id,
                'inicio' => '2027-01-01',
                'termino' => '2027-12-31',
                'motivo' => 'Falha de trilha',
                'decisao_ref' => 'DELIB-PG-DES-3',
            ], $gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, DesignacaoServico::query()->where('encargo_id', $cki->id)->count());
    }

    public function test_constraints_de_designacao_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $tr = Encargo::query()->where('codigo', 'TR')->firstOrFail();
        $pessoa = $this->pessoa('Titular Constraint');
        $designacao = app(DesignarTitular::class)->criar([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $tr->id,
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => 'Base',
            'decisao_ref' => 'DELIB-PG-DES-4',
        ], $gestor);

        foreach ([
            ['revisao' => 0],
            ['status' => 'vago'],
            ['substitui_id' => $designacao->id],
        ] as $tentativa) {
            DB::beginTransaction();
            try {
                DB::table('designacoes_servico')->where('id', $designacao->id)->update($tentativa);
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            } finally {
                DB::rollBack();
            }
        }
        $mod = Encargo::query()->where('codigo', 'MOD')->firstOrFail();
        DB::beginTransaction();
        try {
            DB::table('encargos')->where('id', $mod->id)->update(['tipo' => 'mesa']);
            $this->fail('Trigger deveria impedir mudança de tipo do encargo.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('D4', $e->getMessage());
        } finally {
            DB::rollBack();
        }
        $this->assertSame('moderacao', Encargo::query()->findOrFail($mod->id)->tipo);
    }

    public function test_d4_trigger_serializa_transacoes_concorrentes_da_mesma_pessoa(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $tr = Encargo::query()->where('codigo', 'TR')->firstOrFail();
        $cki = Encargo::query()->where('codigo', 'CKI')->firstOrFail();
        $pessoa = $this->pessoa('Titular Concorrência D4');
        $base = (array) config('database.connections.pgsql');
        config(['database.connections.pgsql_conc' => $base]);
        DB::purge('pgsql_conc');
        $b = DB::connection('pgsql_conc');
        $b->beginTransaction();
        try {
            // Segura o advisory lock transacional que o trigger usa para serializar por pessoa.
            $b->select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:mesa:'.$pessoa->id]);
            DB::statement("SET lock_timeout = '300ms'");
            DB::beginTransaction();
            try {
                DB::table('designacoes_servico')->insert([
                    'pessoa_id' => $pessoa->id,
                    'encargo_id' => $tr->id,
                    'inicio' => '2027-01-01 00:00:00+00',
                    'termino' => '2028-01-01 00:00:00+00',
                    'status' => 'ativo',
                    'motivo' => 'Concorrência direta',
                    'decisao_ref' => 'DELIB-PG-DES-CONC',
                    'revisao' => 1,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
                $this->fail('O trigger deveria aguardar o advisory lock da pessoa.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('lock timeout', strtolower($e->getMessage()));
            } finally {
                DB::rollBack();
                DB::statement("SET lock_timeout = '5s'");
            }
            $b->rollBack();
            // Após liberar, o mesmo insert direto passa; a segunda Mesa sobreposta é recusada pelo trigger.
            DB::beginTransaction();
            try {
                DB::table('designacoes_servico')->insert([
                    'pessoa_id' => $pessoa->id,
                    'encargo_id' => $tr->id,
                    'inicio' => '2027-01-01 00:00:00+00',
                    'termino' => '2028-01-01 00:00:00+00',
                    'status' => 'ativo',
                    'motivo' => 'Base D4',
                    'decisao_ref' => 'DELIB-PG-DES-D4',
                    'revisao' => 1,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
                try {
                    DB::table('designacoes_servico')->insert([
                        'pessoa_id' => $pessoa->id,
                        'encargo_id' => $cki->id,
                        'inicio' => '2027-02-01 00:00:00+00',
                        'termino' => '2027-12-01 00:00:00+00',
                        'status' => 'ativo',
                        'motivo' => 'Segunda Mesa',
                        'decisao_ref' => 'DELIB-PG-DES-D4-2',
                        'revisao' => 1,
                        'created_at' => now()->utc(),
                        'updated_at' => now()->utc(),
                    ]);
                    $this->fail('Trigger deveria recusar dois encargos da Mesa.');
                } catch (QueryException $e) {
                    $this->assertStringContainsString('D4', $e->getMessage());
                }
            } finally {
                DB::rollBack();
            }
        } finally {
            if ($b->transactionLevel() > 0) {
                $b->rollBack();
            }
        }
    }
}
