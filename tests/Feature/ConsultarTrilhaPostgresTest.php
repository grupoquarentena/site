<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class ConsultarTrilhaPostgresTest extends TestCase
{
    use ExigePostgres;

    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
    }

    public function test_trilha_e_append_only_no_postgres_inclusive_sql_direto(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $auditoria = app(RegistrarAuditoria::class)->registrar([
            'acao' => 'teste.append',
            'ator_tipo' => 'sistema',
            'origem' => 'console',
            'modulo' => 'teste',
            'entidade' => 'sintetica',
            'entidade_id' => '77',
        ]);

        foreach ([
            'update' => fn () => DB::transaction(fn () => DB::table('auditorias')->where('id', $auditoria->id)->update(['acao' => 'adulterada'])),
            'delete' => fn () => DB::transaction(fn () => DB::table('auditorias')->where('id', $auditoria->id)->delete()),
            'truncate' => fn () => DB::transaction(fn () => DB::statement('TRUNCATE TABLE auditorias CASCADE')),
        ] as $operacao => $executar) {
            try {
                $executar();
                $this->fail('Append-only deveria bloquear '.$operacao.' direto.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseHas('auditorias', ['id' => $auditoria->id, 'acao' => 'teste.append']);
        // Inserção continua permitida (fluxo normal append-only).
        $nova = app(RegistrarAuditoria::class)->registrar(['acao' => 'teste.append.2', 'entidade' => 'sintetica']);
        $this->assertNotNull($nova->id);
    }
}
