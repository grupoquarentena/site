<?php

namespace Tests\Feature;

use App\Models\ModeloMensagem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class ModeloMensagemPostgresTest extends TestCase
{
    use ExigePostgres;

    public function test_constraints_de_versao_e_chave_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $modelo = ModeloMensagem::query()->create(['chave' => 'pg_modelo', 'nome' => 'PG', 'tipo' => 'mensagem', 'ativo' => false, 'variaveis' => [], 'versao' => 0, 'revisao' => 0]);
        foreach ([
            fn () => DB::table('modelos_mensagem')->insert(['chave' => 'pg_modelo', 'nome' => 'Dup', 'tipo' => 'mensagem', 'ativo' => false, 'variaveis' => json_encode([]), 'versao' => 0, 'revisao' => 0, 'created_at' => now(), 'updated_at' => now()]),
            fn () => DB::table('modelos_mensagem')->where('id', $modelo->id)->update(['tipo' => 'invalido']),
            fn () => DB::table('versoes_modelo')->insert(['modelo_id' => $modelo->id, 'versao' => 0, 'conteudo_cipher' => 'x', 'variaveis' => json_encode([]), 'autor_id' => null, 'criado_em' => now()]),
        ] as $tentativa) {
            DB::beginTransaction();
            try {
                $tentativa();
                $this->fail('Constraint deveria recusar.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            } finally {
                DB::rollBack();
            }
        }
        $this->assertSame(1, ModeloMensagem::query()->where('chave', 'pg_modelo')->count());
    }
}
