<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\ConciliarMandatos;
use App\Funcionalidades\Servico\EncerrarMandato;
use App\Models\Auditoria;
use App\Models\ConfirmacaoServico;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\RegraServico;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class ConciliarMandatosPostgresTest extends TestCase
{
    use ExigePostgres;

    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
        if (RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->doesntExist()) {
            RegraServico::query()->create(['chave' => 'destituicao_duas_faltas_recaida', 'habilitada' => false]);
        }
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
        $pessoa = $this->pessoa('Gestor Manut PG');
        $u = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'gestor-manut-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $this->designacaoAtiva($pessoa, 'CG');

        return $u;
    }

    private function designacaoAtiva(Pessoa $pessoa, string $codigo, ?\DateTimeInterface $inicio = null, ?\DateTimeInterface $termino = null): DesignacaoServico
    {
        $encargo = Encargo::query()->where('codigo', $codigo)->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $encargo->id,
            'inicio' => $inicio ?? now()->subDays(2),
            'termino' => $termino ?? now()->addDays(30),
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $d;
    }

    public function test_disputa_entre_confirmacao_e_encerramento_manual_transicao_unica_e_indice_unico(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        config(['identidade.confirmadores_d5' => ['Conselho Fiscal NA']]);
        $servico = app(ConciliarMandatos::class);
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();
        $servico->habilitarRegra($regra->id, true, 'DELIB-PG-1', true, $gestor);
        $regra->refresh();

        // 1) Encerramento manual vence antes: confirmação obsoleta é cancelada sem efeito.
        $d1 = $this->designacaoAtiva($this->pessoa('Titular PG Disputa 1'), 'TR');
        $c1 = $servico->criarConfirmacao($d1->id, $regra->id, 'Conselho Fiscal NA', 'ATA-PG-1', 'Fato confirmado', $gestor);
        app(EncerrarMandato::class)->encerrar($d1->id, 'entregue', 'Renúncia', null, true, 1, $gestor);
        $this->assertNull($servico->processarConfirmacao($c1->id));
        $this->assertSame('entregue', $d1->fresh()->status);
        $this->assertSame('cancelada', $c1->fresh()->estado);
        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->where('entidade_id', (string) $d1->id)->count());

        // 2) Confirmação vence antes: encerramento manual posterior não transita de novo.
        $d2 = $this->designacaoAtiva($this->pessoa('Titular PG Disputa 2'), 'CKI');
        $c2 = $servico->criarConfirmacao($d2->id, $regra->id, 'Conselho Fiscal NA', 'ATA-PG-2', 'Fato confirmado', $gestor);
        $this->assertNotNull($servico->processarConfirmacao($c2->id));
        $this->assertSame('destituido', $d2->fresh()->status);
        $this->assertNull($servico->processarConfirmacao($c2->id));
        $this->assertNull(app(EncerrarMandato::class)->encerrarPorSistema($d2->id, 'concluido', 'Tarde demais'));
        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->where('entidade_id', (string) $d2->id)->count());

        // 3) Índice único parcial: duas confirmações aplicadas para a mesma designação/regra/versão são rejeitadas no banco.
        $d3 = $this->designacaoAtiva($this->pessoa('Titular PG Unico'), 'TR');
        $base = [
            'designacao_id' => $d3->id,
            'regra_id' => $regra->id,
            'versao_regra' => (int) $regra->revisao,
            'confirmador_ref' => 'Conselho Fiscal NA',
            'registrado_por_usuario_id' => $gestor->id,
            'motivo' => 'Teste',
            'referencia' => 'ATA-PG-3',
            'correlacao_id' => (string) Str::uuid(),
            'estado' => 'aplicada',
            'revisao' => 1,
        ];
        DB::table('confirmacoes_servico')->insert($base);
        try {
            DB::transaction(function () use ($base): void {
                DB::table('confirmacoes_servico')->insert($base);
            });
            $this->fail('Índice único parcial deveria recusar segunda confirmação aplicada.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, ConfirmacaoServico::query()->where('designacao_id', $d3->id)->where('estado', 'aplicada')->count());
    }

    public function test_rollback_na_falha_de_trilha_e_retomada_sem_duplicar(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        config(['identidade.confirmadores_d5' => ['Conselho Fiscal NA']]);
        $servico = app(ConciliarMandatos::class);
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();
        $servico->habilitarRegra($regra->id, true, 'DELIB-PG-2', true, $gestor);
        $regra->refresh();

        $d = $this->designacaoAtiva($this->pessoa('Titular PG Rollback'), 'TR');
        $c = $servico->criarConfirmacao($d->id, $regra->id, 'Conselho Fiscal NA', 'ATA-PG-4', 'Fato confirmado', $gestor);

        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'mandato.encerrado') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });

        try {
            app(ConciliarMandatos::class)->processarConfirmacao($c->id);
            $this->fail('Falha de trilha deveria reverter a aplicação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('pendente', $c->fresh()->estado);
        $this->assertSame('ativo', $d->fresh()->status);
        $this->assertSame(1, $c->fresh()->revisao);
        $this->assertSame(1, $d->fresh()->revisao);

        // Retomada após falha: aplica exatamente uma vez.
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $this->assertNotNull(app(ConciliarMandatos::class)->processarConfirmacao($c->id));
        $this->assertSame('aplicada', $c->fresh()->estado);
        $this->assertSame('destituido', $d->fresh()->status);
        $this->assertSame(1, Auditoria::query()->where('acao', 'mandato.encerrado')->where('entidade_id', (string) $d->id)->count());
        $this->assertNull(app(ConciliarMandatos::class)->processarConfirmacao($c->id));
    }

    public function test_constraints_de_confirmacao_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $d = $this->designacaoAtiva($this->pessoa('Titular PG Constraint Conf'), 'TR');
        $regra = RegraServico::query()->where('chave', 'destituicao_duas_faltas_recaida')->firstOrFail();
        $id = DB::table('confirmacoes_servico')->insertGetId([
            'designacao_id' => $d->id,
            'regra_id' => $regra->id,
            'versao_regra' => 1,
            'confirmador_ref' => 'X',
            'registrado_por_usuario_id' => $gestor->id,
            'motivo' => 'Teste',
            'referencia' => 'R',
            'correlacao_id' => (string) Str::uuid(),
            'estado' => 'pendente',
            'revisao' => 1,
        ]);

        foreach ([
            ['estado' => 'suspensa'],
            ['revisao' => 0],
            ['versao_regra' => 0],
        ] as $tentativa) {
            try {
                DB::table('confirmacoes_servico')->where('id', $id)->update($tentativa);
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
