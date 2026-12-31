<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\InicializarMesa;
use App\Funcionalidades\Identidade\Reautenticacao;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Inicializacao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\Support\ProvaSintetica;
use Tests\TestCase;

/**
 * Cenários que exigem PostgreSQL real: constraints, imutabilidade por SQL direto e unicidade.
 */
class InicializarMesaPostgresTest extends TestCase
{
    use ExigePostgres;

    private string $dir;

    private Usuario $operador;

    private Pessoa $beneficiario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/estado-'.Str::random(8));
        ProvaSintetica::configurar($this->dir);
        ProvaSintetica::prepararEstado($this->dir);
        $this->operador = $this->criarUsuario('operador@example.invalid', 'Operador Exemplo');
        $this->beneficiario = $this->criarUsuario('beneficiaria@example.invalid', 'Beneficiaria Exemplo')->pessoa;
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            foreach (glob($this->dir.'/*') ?: [] as $arquivo) {
                unlink($arquivo);
            }
            if (is_dir($this->dir)) {
                rmdir($this->dir);
            }
        }
        parent::tearDown();
    }

    private function criarUsuario(string $email, string $nome, bool $ativo = true): Usuario
    {
        $pessoa = Pessoa::query()->create(['nome_exibicao' => $nome, 'ativo' => $ativo]);

        return Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => 'senha-de-teste-exemplo',
            'ativo' => $ativo,
        ]);
    }

    private function inicializar(): void
    {
        $prova = ProvaSintetica::prova([
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'encargo' => 'SG',
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => 'Teste sintético da primeira designação',
        ]);
        app(InicializarMesa::class)->executar([
            'operador_id' => $this->operador->id,
            'beneficiario_id' => $this->beneficiario->id,
            'encargo' => 'SG',
            'inicio' => '2026-12-01',
            'termino' => '2027-05-31',
            'motivo' => 'Teste sintético da primeira designação',
            'prova' => $prova,
            'token' => app(Reautenticacao::class)->emitir($this->operador, 'senha-de-teste-exemplo'),
        ]);
    }

    public function test_trilha_e_marca_sao_imutaveis_por_sql_direto(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $this->inicializar();
        $this->assertSame(1, Inicializacao::query()->count());
        $this->assertGreaterThan(0, Auditoria::query()->count());

        foreach (['auditorias', 'inicializacoes'] as $tabela) {
            try {
                DB::statement("UPDATE {$tabela} SET id = id");
                $this->fail("UPDATE em {$tabela} deveria falhar.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
            try {
                DB::statement("DELETE FROM {$tabela}");
                $this->fail("DELETE em {$tabela} deveria falhar.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
            try {
                DB::statement("TRUNCATE {$tabela} CASCADE");
                $this->fail("TRUNCATE em {$tabela} deveria falhar.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_constraints_de_dominio_sao_efetivas_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $encargo = Encargo::query()->firstOrCreate(['codigo' => 'CG'], ['nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'ativo' => true]);

        try {
            DesignacaoServico::query()->create([
                'pessoa_id' => $this->beneficiario->id,
                'encargo_id' => $encargo->id,
                'inicio' => now(),
                'termino' => now()->addYear(),
                'status' => 'vago',
            ]);
            $this->fail('status inválido deveria falhar.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DesignacaoServico::query()->create([
                'pessoa_id' => $this->beneficiario->id,
                'encargo_id' => $encargo->id,
                'inicio' => now()->addYear(),
                'termino' => now(),
                'status' => 'ativo',
            ]);
            $this->fail('intervalo invertido deveria falhar.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_unicidade_da_marca_impede_segunda_insercao(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $this->inicializar();
        $original = Inicializacao::query()->firstOrFail();

        try {
            DB::table('inicializacoes')->insert([
                'instalacao_id' => 'outra-instalacao',
                'singleton' => true,
                'prova_id' => 'prova-'.$original->prova_id,
                'consumida_em' => now(),
                'operador_id' => $this->operador->id,
                'beneficiario_id' => $this->beneficiario->id,
                'designacao_id' => $original->designacao_id,
                'auditoria_id' => $original->auditoria_id,
                'aprovador' => 'Outro',
                'referencia' => 'REF',
                'digest' => str_repeat('a', 64),
            ]);
            $this->fail('Segunda linha de inicialização deveria falhar pela unicidade.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
