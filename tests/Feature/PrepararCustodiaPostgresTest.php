<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\PrepararCustodia;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Identidade\VerificarFatores;
use App\Models\Auditoria;
use App\Models\Custodia;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\Support\ProvaSintetica;
use Tests\TestCase;

class PrepararCustodiaPostgresTest extends TestCase
{
    use ExigePostgres;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/custodia-pg-'.Str::random(6));
        ProvaSintetica::configurar($this->dir);
        ProvaSintetica::prepararEstado($this->dir);
    }

    private function usuario(): Usuario
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = 'Custodiante PG';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $u = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'custodia-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        config([
            'identidade.custodia_habilitada' => true,
            'identidade.custodia_politica_versao' => 'D7-v1',
            'identidade.custodia_elegiveis' => [$u->email],
            'identidade.custodia_metodos_mfa' => ['totp_sintetico'],
            'identidade.custodia_prova_recuperacao_hash' => app(VerificarFatores::class)->hash('PROVA-PG-1'),
            'identidade.custodia_ensaio_recuperacao_ok' => true,
            'identidade.custodia_ttl_horas' => 12,
            'identidade.custodia_inatividade_dias' => 30,
        ]);

        return $u;
    }

    public function test_unica_ativa_e_constraints_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $u = $this->usuario();
        $custodia = app(PrepararCustodia::class)->preparar($u, 'cofre-pg', 'totp_sintetico', 'F1', 'Inicial', true);
        $base = [
            'instalacao_id' => 'instalacao-teste',
            'usuario_id' => $u->id,
            'referencia_cofre' => 'cofre-pg-2',
            'politica_versao' => 'D7-v1',
            'versao' => 1,
            'metodo_mfa' => 'totp_sintetico',
            'verificador' => str_repeat('a', 64),
            'estado' => 'ativa',
            'revisao' => 1,
        ];
        try {
            DB::transaction(fn () => DB::table('custodias')->insert($base));
            $this->fail('Índice único parcial deveria recusar segunda custódia ativa.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        foreach ([['estado' => 'pendente'], ['revisao' => 0], ['versao' => 0]] as $tentativa) {
            try {
                DB::transaction(fn () => DB::table('custodias')->where('id', $custodia->id)->update($tentativa));
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, Custodia::query()->where('estado', 'ativa')->count());
    }

    public function test_rollback_de_trilha_na_rotacao_e_retry(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $u = $this->usuario();
        $servico = app(PrepararCustodia::class);
        $custodia = $servico->preparar($u, 'cofre-pg', 'totp_sintetico', 'F1', 'Inicial', true);
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'custodia.rotacionada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(PrepararCustodia::class)->rotacionar($custodia->id, $u, 'F2', 'Rotação', true);
            $this->fail('Falha de trilha deveria reverter a rotação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $custodia->refresh();
        $this->assertSame(1, $custodia->versao);
        $this->assertTrue(app(PrepararCustodia::class)->verificarFator($custodia, 'F1'));

        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $rot = app(PrepararCustodia::class)->rotacionar($custodia->id, $u, 'F2', 'Rotação', true);
        $this->assertSame(2, $rot->versao);
        $this->assertTrue(app(PrepararCustodia::class)->verificarFator($rot, 'F2'));
        $this->assertSame(1, Auditoria::query()->where('acao', 'custodia.rotacionada')->count());
    }
}
