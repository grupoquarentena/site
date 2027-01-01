<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\DelegarCapacidade;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Permissao;
use App\Models\PermissaoUsuario;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class DelegarCapacidadePostgresTest extends TestCase
{
    use ExigePostgres;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00', 'America/Bahia'));
        app(CatalogoEncargos::class)->garantir();
        foreach ([
            ['chave' => 'gestao_pessoas', 'descricao' => 'Gestão de pessoas', 'dominio' => 'identidade'],
            ['chave' => 'gestao_contas', 'descricao' => 'Gestão de contas', 'dominio' => 'identidade'],
            ['chave' => 'gestao_encargos', 'descricao' => 'Gestão do catálogo de encargos', 'dominio' => 'servico'],
            ['chave' => 'gestao_designacoes', 'descricao' => 'Gestão de designações', 'dominio' => 'servico'],
        ] as $p) {
            if (Permissao::query()->where('chave', $p['chave'])->doesntExist()) {
                Permissao::query()->create($p);
            }
        }
        config([
            'identidade.delegacoes_habilitadas' => true,
            'identidade.delegacoes_permitidas_d6' => ['gestao_pessoas', 'gestao_designacoes'],
        ]);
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

    private function conta(Pessoa $pessoa, string $email): Usuario
    {
        $conta = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => $email,
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $conta->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $conta;
    }

    private function gestor(): Usuario
    {
        $pessoa = $this->pessoa('Gestor Del PG');
        $u = $this->conta($pessoa, 'gestor-del-pg@example.invalid');
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $pessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => '2026-12-01T03:00:00+00:00',
            'termino' => '2027-02-01T03:00:00+00:00',
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $u;
    }

    public function test_rollback_em_falha_de_trilha_na_concessao_e_revogacao(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $destino = $this->pessoa('Pessoa PG Delegada');
        $destinatario = $this->conta($destino, 'destino-pg-del@example.invalid');
        $servico = app(DelegarCapacidade::class);
        $original = app(RegistrarAuditoria::class);

        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (in_array($dados['acao'] ?? null, ['delegacao.concedida', 'delegacao.revogada'], true)) {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });

        try {
            app(DelegarCapacidade::class)->criar($destinatario->id, 'gestao_pessoas', '2026-12-01', '2026-12-31', 'leitura', 'Motivo', true, $gestor);
            $this->fail('Falha de trilha deveria reverter a concessão.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, PermissaoUsuario::query()->count());
        $this->assertFalse(app(Capacidades::class)->pode($destino->id, 'gestao_pessoas', null, 'leitura'));

        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $delegacao = app(DelegarCapacidade::class)->criar($destinatario->id, 'gestao_pessoas', '2026-12-01', '2026-12-31', 'leitura', 'Motivo', true, $gestor);
        $this->assertTrue(app(Capacidades::class)->pode($destino->id, 'gestao_pessoas', null, 'leitura'));

        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'delegacao.revogada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(DelegarCapacidade::class)->revogar($delegacao->id, 'Revogar', $gestor);
            $this->fail('Falha de trilha deveria reverter a revogação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $delegacao->refresh();
        $this->assertNull($delegacao->revogada_em);
        $this->assertSame(1, $delegacao->revisao);
        $this->assertTrue(app(Capacidades::class)->pode($destino->id, 'gestao_pessoas', null, 'leitura'));

        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        app(DelegarCapacidade::class)->revogar($delegacao->id, 'Revogar', $gestor);
        $this->assertNotNull($delegacao->fresh()->revogada_em);
        $this->assertFalse(app(Capacidades::class)->pode($destino->id, 'gestao_pessoas', null, 'leitura'));
    }

    public function test_constraints_de_delegacao_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $destinatario = $this->conta($this->pessoa('Pessoa PG Constraint Del'), 'constraint-pg-del@example.invalid');
        $delegacao = app(DelegarCapacidade::class)->criar($destinatario->id, 'gestao_pessoas', '2026-12-01', '2026-12-31', 'leitura', 'Motivo', true, $gestor);

        foreach ([
            ['revisao' => 0],
            ['validade' => $delegacao->inicio->format('Y-m-d H:i:sP')],
            ['usuario_id' => 999999],
        ] as $tentativa) {
            try {
                DB::transaction(function () use ($delegacao, $tentativa): void {
                    DB::table('permissoes_usuario')->where('id', $delegacao->id)->update($tentativa);
                });
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }
}
