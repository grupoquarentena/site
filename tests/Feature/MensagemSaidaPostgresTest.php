<?php

namespace Tests\Feature;

use App\Models\GrupoMensagem;
use App\Models\MensagemSaida;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class MensagemSaidaPostgresTest extends TestCase
{
    use ExigePostgres;

    public function test_constraints_de_status_e_idempotencia_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $grupo = GrupoMensagem::query()->create([
            'nome' => 'Grupo PG',
            'identificador_cipher' => '120363000000000099@g.us',
            'identificador_hash' => hash('sha256', 'pg-group'),
            'finalidade' => 'servico',
            'ativo' => true,
        ]);
        $chave = 'teste:pg:'.Str::uuid();
        $base = [
            'grupo_id' => $grupo->id,
            'modelo_chave' => 'teste_institucional_v1',
            'modelo_versao' => 1,
            'dono_modulo' => 'comunicacao',
            'origem' => 'web',
            'correlacao' => (string) Str::uuid(),
            'status' => 'pendente',
            'chave_idempotencia' => $chave,
            'tentativas' => 0,
            'atualizado_em' => now()->utc(),
        ];
        MensagemSaida::query()->create($base);
        foreach ([
            fn () => DB::table('mensagens_saida')->insert($base + ['created_at' => now(), 'updated_at' => now()]),
            fn () => DB::table('mensagens_saida')->where('chave_idempotencia', $chave)->update(['status' => 'invalido']),
            fn () => DB::table('mensagens_saida')->where('chave_idempotencia', $chave)->update(['origem' => 'livre']),
            fn () => DB::table('mensagens_saida')->where('chave_idempotencia', $chave)->update(['papel' => 'OUTRO']),
        ] as $tentativa) {
            DB::beginTransaction();
            try {
                $tentativa();
                $this->fail('Constraint deveria recusar valor inválido.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            } finally {
                DB::rollBack();
            }
        }
        $this->assertSame(1, MensagemSaida::query()->where('chave_idempotencia', $chave)->count());
    }
}
