<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ReceberSolicitacao;
use App\Funcionalidades\Comunicacao\TratarSolicitacao;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\SolicitacaoAtendimento;
use App\Models\TratamentoAtendimento;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class TriagemPostgresTest extends TestCase
{
    use ExigePostgres;

    private Usuario $gestor;

    private SolicitacaoAtendimento $pedido;

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->exigirPostgres()) {
            return;
        }
        app(CatalogoEncargos::class)->garantir();
        config(['triagem.habilitada' => true, 'triagem.resposta_habilitada' => true, 'triagem.alvos_permitidos' => ['referencia_publica'], 'triagem.conferentes' => ['conferente-pg@example.invalid'], 'recepcao.habilitavel' => true]);
        $p = new Pessoa;
        $p->nome_exibicao = 'Gestor Triagem PG';
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();
        $this->gestor = Usuario::query()->create(['pessoa_id' => $p->id, 'email' => 'gestor-triagem-pg@example.invalid', 'password' => 'x', 'ativo' => true]);
        $this->gestor->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create(['pessoa_id' => $p->id, 'encargo_id' => $cg->id, 'inicio' => '2026-12-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo']);
        $d->forceFill(['revisao' => 1])->save();
        $rec = app(ReceberSolicitacao::class);
        $rec->definirHabilitacao(true, 0, 'Sintético PG', $this->gestor);
        $r = $rec->receber(['categoria' => 'duvida_geral', 'relato' => 'Relato PG secreto Rua Kit 9'], (string) Str::uuid(), (string) Str::uuid());
        $this->pedido = SolicitacaoAtendimento::query()->where('protocolo', $r['protocolo'])->firstOrFail();
    }

    public function test_constraints_rollback_e_integridade_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $servico = app(TratarSolicitacao::class);

        // Falha de trilha reverte atribuição/tratamento/versão.
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'atendimento.atribuir') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(TratarSolicitacao::class)->atribuir($this->pedido->id, $this->gestor->id, 'Sem trilha', 1, $this->gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertNull($this->pedido->fresh()->responsavel_id);
        $this->assertSame(1, $this->pedido->fresh()->versao);
        $this->assertSame(0, TratamentoAtendimento::query()->where('solicitacao_id', $this->pedido->id)->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        $servico = app(TratarSolicitacao::class);
        $servico->atribuir($this->pedido->id, $this->gestor->id, 'Atribuição válida', 1, $this->gestor);
        $this->assertSame(2, $this->pedido->fresh()->versao);
        $this->assertSame(1, TratamentoAtendimento::query()->where('solicitacao_id', $this->pedido->id)->count());

        // CHECK alvo em par (só tipo ou só id inválidos por SQL direto).
        foreach ([['alvo_tipo' => 'referencia_publica', 'alvo_id' => null], ['alvo_tipo' => null, 'alvo_id' => '1']] as $t) {
            try {
                DB::transaction(fn () => DB::table('solicitacoes_atendimento')->where('id', $this->pedido->id)->update($t));
                $this->fail('CHECK de alvo em par deveria recusar: '.json_encode($t));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        // CHECKs e UNIQUE(solicitacao, versao) nos tratamentos.
        $base = [
            'solicitacao_id' => $this->pedido->id, 'versao' => 2, 'autor_id' => $this->gestor->id,
            'instante_utc' => now()->utc(), 'acao' => 'atribuir', 'estado' => 'em_analise', 'correlacao' => (string) Str::uuid(),
            'created_at' => now(), 'updated_at' => now(),
        ];
        foreach ([
            array_merge($base, ['versao' => 99, 'acao' => 'inventada']),
            array_merge($base, ['versao' => 99, 'estado' => 'inventado']),
            array_merge($base, ['versao' => 99, 'resultado' => 'inventado']),
            array_merge($base, ['versao' => 0]),
            $base, // versão 2 duplicada
        ] as $t) {
            try {
                DB::transaction(fn () => DB::table('tratamentos_atendimento')->insert($t));
                $this->fail('Constraint deveria recusar: '.json_encode(array_intersect_key($t, array_flip(['versao', 'acao', 'estado', 'resultado']))));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        // FK restrict: não exclui solicitação com tratamento.
        try {
            DB::transaction(fn () => DB::table('solicitacoes_atendimento')->where('id', $this->pedido->id)->delete());
            $this->fail('FK restrict deveria recusar exclusão.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // Original cifrado permanece fora de claro no banco e trilha da triagem não contém conteúdo.
        $bruto = DB::table('solicitacoes_atendimento')->where('id', $this->pedido->id)->first();
        $this->assertStringNotContainsString('Relato PG secreto', json_encode((array) $bruto));
        $audits = Auditoria::query()->where('acao', 'like', 'atendimento.%')->get()->toJson();
        $this->assertStringNotContainsString('Relato PG secreto', $audits);
    }

    public function test_disputa_real_entre_duas_conexoes_usa_bloqueio_e_nao_sobrescreve(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $base = (array) config('database.connections.pgsql');
        config(['database.connections.pgsql_conc' => $base]);
        DB::purge('pgsql_conc');
        $b = DB::connection('pgsql_conc');
        $protocolo = 'QNA-CONC-'.Str::upper(Str::random(10));
        $b->table('solicitacoes_atendimento')->insert([
            'protocolo' => $protocolo, 'categoria' => 'outro', 'relato_cifrado' => 'cifra-sintetica',
            'chave_ref' => 'app.key', 'contexto_protegido' => hash('sha256', 'ctx'.$protocolo),
            'submissao_protegida' => hash('sha256', $protocolo), 'identidade_operacao_protegida' => 'hash-sintetico',
            'estado' => 'recebida', 'versao' => 1, 'correlacao' => (string) Str::uuid(),
            'recebida_em' => now()->utc(), 'created_at' => now()->utc(), 'updated_at' => now()->utc(),
        ]);
        $id = (int) $b->table('solicitacoes_atendimento')->where('protocolo', $protocolo)->value('id');

        try {
            $b->beginTransaction();
            $b->select('select id from solicitacoes_atendimento where id = ? for update', [$id]);

            DB::statement("SET lock_timeout = '300ms'");
            try {
                app(TratarSolicitacao::class)->atribuir($id, $this->gestor->id, 'Disputa simultânea', 1, $this->gestor);
                $this->fail('A chamada concorrente deveria aguardar o bloqueio da linha e falhar no lock_timeout.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('lock timeout', strtolower($e->getMessage()));
            } finally {
                DB::statement("SET lock_timeout = '5s'");
            }
            $this->assertNull($b->table('solicitacoes_atendimento')->where('id', $id)->value('responsavel_id'));
            $this->assertSame(1, (int) $b->table('solicitacoes_atendimento')->where('id', $id)->value('versao'));
            $b->rollBack();

            // Liberado o bloqueio, a operação com revisão correta conclui; o savepoint é desfeito para não deixar resíduo.
            DB::beginTransaction();
            try {
                $atualizada = app(TratarSolicitacao::class)->atribuir($id, $this->gestor->id, 'Após liberar bloqueio', 1, $this->gestor);
                $this->assertSame(2, (int) $atualizada->versao);
            } finally {
                DB::rollBack();
            }
        } finally {
            if ($b->transactionLevel() > 0) {
                $b->rollBack();
            }
            $b->table('tratamentos_atendimento')->where('solicitacao_id', $id)->delete();
            $b->table('solicitacoes_atendimento')->where('id', $id)->delete();
        }
    }
}
