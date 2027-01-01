<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Funcionalidades\Integracoes\ValidarIntegracao;
use App\Models\CredencialIntegracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Integracao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class IntegracaoPostgresTest extends TestCase
{
    use ExigePostgres;

    protected function setUp(): void
    {
        parent::setUp();
        config(['comunicacao.integracoes.hosts_permitidos' => ['integracoes.example.com']]);
        $this->app->instance(ResolverEnderecos::class, new class extends ResolverEnderecos
        {
            /** @return list<string> */
            public function resolver(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    private function gestor(): Usuario
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = 'Gestor Integração PG';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'gestor-int-pg-'.Str::random(5).'@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $encargo = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $conta;
    }

    public function test_constraints_e_bloqueio_concorrente_preservam_revisao(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $integracao = Integracao::query()->create([
            'chave' => 'evolution',
            'nome' => 'Evolution API',
            'endpoint' => 'https://integracoes.example.com/api',
            'versao_api' => 'v1',
            'ativo' => false,
            'editavel_por' => 'CG,SG',
            'escopo' => 'comunicacao',
            'revisao' => 1,
        ]);
        CredencialIntegracao::query()->create([
            'integracao_id' => $integracao->id,
            'provedor' => 'evolution',
            'segredo_ref' => 'db:credencial_integracao',
            'segredo_cifrado' => 'segredo-super-secreto-123',
            'rotacionado_em' => now()->utc(),
            'versao' => 1,
        ]);

        foreach ([
            fn () => DB::table('integracoes')->insert(['chave' => 'evolution', 'nome' => 'Duplicada', 'versao_api' => 'v1', 'editavel_por' => 'CG,SG', 'escopo' => 'comunicacao', 'revisao' => 1, 'created_at' => now(), 'updated_at' => now()]),
            fn () => DB::table('credenciais_integracao')->insert(['integracao_id' => $integracao->id, 'provedor' => 'evolution', 'segredo_ref' => 'db', 'rotacionado_em' => now(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]),
        ] as $tentativa) {
            DB::beginTransaction();
            try {
                $tentativa();
                $this->fail('Constraint deveria recusar duplicidade.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            } finally {
                DB::rollBack();
            }
        }

        $base = (array) config('database.connections.pgsql');
        config(['database.connections.pgsql_conc' => $base]);
        DB::purge('pgsql_conc');
        $b = DB::connection('pgsql_conc');
        $servico = app(ValidarIntegracao::class);
        $b->beginTransaction();
        try {
            $b->select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:integracao:evolution']);
            DB::statement("SET lock_timeout = '300ms'");
            DB::beginTransaction();
            try {
                $servico->salvar('evolution', [
                    'endpoint' => 'https://integracoes.example.com/api',
                    'versao_api' => 'v1',
                    'ativo' => false,
                    'parametros' => [],
                ], 1, $gestor);
                $this->fail('A chamada concorrente deveria aguardar o bloqueio e falhar no timeout.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('lock timeout', strtolower($e->getMessage()));
            } finally {
                DB::rollBack();
                DB::statement("SET lock_timeout = '5s'");
            }
            $b->rollBack();
        } finally {
            if ($b->transactionLevel() > 0) {
                $b->rollBack();
            }
        }
        $this->assertSame(1, (int) Integracao::query()->findOrFail($integracao->id)->revisao);
        $servico->salvar('evolution', [
            'endpoint' => 'https://integracoes.example.com/api',
            'versao_api' => 'v2',
            'ativo' => false,
            'parametros' => [],
        ], 1, $gestor);
        $this->assertSame(2, (int) Integracao::query()->findOrFail($integracao->id)->revisao);
    }
}
