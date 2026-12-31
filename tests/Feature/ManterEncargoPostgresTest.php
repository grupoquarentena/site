<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\ManterEncargo;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class ManterEncargoPostgresTest extends TestCase
{
    use ExigePostgres;

    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
    }

    private function gestor(): Usuario
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = 'Gestor Enc PG';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $usuario = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'gestor-enc-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $usuario->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => now()->subDay(),
            'termino' => now()->addDays(30),
            'status' => 'ativo',
        ]);

        return $usuario;
    }

    public function test_revisao_concorrente_e_falha_de_trilha_revertem(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $servico = app(ManterEncargo::class);
        $encargo = $servico->criar([
            'codigo' => 'PGX',
            'nome' => 'Encargo PG X',
            'tipo' => 'mesa',
            'responsabilidades' => ['Responsabilidade única'],
            'duracao_quantidade' => 1,
            'duracao_unidade' => 'ano',
            'decisao_ref' => 'DELIB-PG-1',
            'motivo' => 'Criação PG',
        ], $gestor);

        $servico->atualizar($encargo->id, ['decisao_ref' => 'DELIB-PG-2', 'motivo' => 'Ajuste PG', 'nome' => 'Encargo PG Y'], 1, $gestor);

        try {
            $servico->atualizar($encargo->id, ['decisao_ref' => 'DELIB-PG-3', 'motivo' => 'Ajuste PG', 'nome' => 'Encargo PG Z'], 1, $gestor);
            $this->fail('Revisão obsoleta deveria conflitar.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(2, $encargo->fresh()->revisao);

        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'encargo.actualizado') {
                    throw new \RuntimeException('falha simulada');
                }

                return parent::registrar($dados);
            }
        });

        try {
            app(ManterEncargo::class)->atualizar($encargo->id, ['decisao_ref' => 'DELIB-PG-4', 'motivo' => 'Ajuste PG', 'nome' => 'Encargo PG W'], 2, $gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $atual = $encargo->fresh();
        $this->assertSame('Encargo PG Y', $atual->nome);
        $this->assertSame(2, $atual->revisao);
        $this->assertSame('DELIB-PG-2', $atual->decisao_ref);
    }

    public function test_constraints_de_duracao_e_revisao_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();

        foreach ([
            ['duracao_unidade' => 'dia'],
            ['duracao_quantidade' => 0],
            ['revisao' => 0],
        ] as $tentativa) {
            try {
                DB::table('encargos')->where('id', $cg->id)->update($tentativa);
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
