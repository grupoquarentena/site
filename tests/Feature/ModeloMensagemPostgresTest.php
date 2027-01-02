<?php

namespace Tests\Feature;

use App\Models\ModeloMensagem;
use App\Models\Pessoa;
use App\Models\Usuario;
use App\Models\VersaoModelo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        $autor = Usuario::query()->create(['pessoa_id' => Pessoa::query()->create(['nome_exibicao' => 'PG', 'ativo' => true, 'revisao' => 1])->id, 'email' => 'pg-'.Str::random(5).'@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true]);
        $v = VersaoModelo::query()->create(['modelo_id' => $modelo->id, 'versao' => 1, 'conteudo_cipher' => 'texto', 'variaveis' => [], 'autor_id' => $autor->id, 'criado_em' => now()->utc()]);
        DB::beginTransaction();
        try {
            DB::table('versoes_modelo')->where('id', $v->id)->update(['conteudo_cipher' => 'outro']);
            $this->fail('Trigger deveria impedir alteração de conteúdo.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::rollBack();
        }
    }
}
