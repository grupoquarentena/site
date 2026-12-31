<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ReceberSolicitacao;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\EventoOutbox;
use App\Models\Pessoa;
use App\Models\SolicitacaoAtendimento;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class RecepcaoPostgresTest extends TestCase
{
    use ExigePostgres;

    private Usuario $gestor;

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->exigirPostgres()) {
            return;
        }
        app(CatalogoEncargos::class)->garantir();
        config(['recepcao.habilitavel' => true]);
        $p = new Pessoa;
        $p->nome_exibicao = 'Gestor Recepcao PG';
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();
        $this->gestor = Usuario::query()->create([
            'pessoa_id' => $p->id, 'email' => 'gestor-recepcao-pg@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true,
        ]);
        $this->gestor->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $p->id, 'encargo_id' => $cg->id, 'inicio' => '2026-12-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();
        app(ReceberSolicitacao::class)->definirHabilitacao(true, 0, 'Habilitação sintética PG', $this->gestor);
    }

    public function test_constraints_unicidade_rollback_e_cifragem_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        // Falha de trilha reverte solicitação + outbox (mesma transação).
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'solicitacao.recebida') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(ReceberSolicitacao::class)->receber(['categoria' => 'outro', 'relato' => 'Sem trilha'], (string) Str::uuid(), (string) Str::uuid());
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, SolicitacaoAtendimento::query()->count());
        $this->assertSame(0, EventoOutbox::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        $servico = app(ReceberSolicitacao::class);
        $token = (string) Str::uuid();
        $chave = (string) Str::uuid();
        $r = $servico->receber(['categoria' => 'duvida_geral', 'relato' => 'Relato PG secreto', 'contato' => 'lia@example.invalid'], $token, $chave);
        $s = SolicitacaoAtendimento::query()->where('protocolo', $r['protocolo'])->firstOrFail();
        $this->assertSame(1, EventoOutbox::query()->count());

        // Cifragem em repouso verificada no SQL bruto.
        $bruto = (array) DB::table('solicitacoes_atendimento')->where('id', $s->id)->first();
        $this->assertStringNotContainsString('Relato PG secreto', json_encode($bruto));
        $this->assertStringNotContainsString('lia@example.invalid', json_encode($bruto));

        // UNIQUE(contexto, submissão) impede duplicata por SQL direto.
        $base = [
            'protocolo' => 'QNA-PG-DUP-0001', 'categoria' => 'outro', 'relato_cifrado' => 'x', 'chave_ref' => 'app.key',
            'contexto_protegido' => $s->contexto_protegido, 'submissao_protegida' => $s->submissao_protegida,
            'identidade_operacao_protegida' => 'hash', 'estado' => 'recebida', 'versao' => 1, 'correlacao' => (string) Str::uuid(),
            'recebida_em' => now()->utc(), 'created_at' => now(), 'updated_at' => now(),
        ];
        try {
            DB::transaction(fn () => DB::table('solicitacoes_atendimento')->insert($base));
            $this->fail('UNIQUE(contexto,submissao) deveria recusar duplicata.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // CHECK de estado e versão.
        foreach ([['estado' => 'enviado'], ['versao' => 0]] as $tentativa) {
            try {
                DB::transaction(fn () => DB::table('solicitacoes_atendimento')->where('id', $s->id)->update($tentativa));
                $this->fail('CHECK deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        // CHECK de intenções: exatamente CG e SG, em ordem, com chaves não vazias e distintas.
        $evento = EventoOutbox::query()->firstOrFail();
        foreach ([
            [['papel' => 'CG', 'chave' => 'x']],
            [['papel' => 'SG', 'chave' => 'x'], ['papel' => 'CG', 'chave' => 'y']],
            [['papel' => 'CG', 'chave' => 'x'], ['papel' => 'CG', 'chave' => 'y']],
            [['papel' => 'CG', 'chave' => 'x'], ['papel' => 'SG', 'chave' => 'x']],
            [['papel' => 'CG', 'chave' => ''], ['papel' => 'SG', 'chave' => 'y']],
        ] as $intencoesInvalidas) {
            try {
                DB::transaction(fn () => DB::table('eventos_outbox')->where('id', $evento->id)->update(['intencoes' => json_encode($intencoesInvalidas)]));
                $this->fail('CHECK de intenções deveria recusar envelope inválido: '.json_encode($intencoesInvalidas));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        // UNIQUE(solicitação, tipo) impede segundo evento de recepção para a mesma solicitação.
        try {
            DB::transaction(fn () => DB::table('eventos_outbox')->insert([
                'tipo' => ReceberSolicitacao::TIPO_EVENTO, 'versao_contrato' => '1.0', 'chave_evento' => 'outra-chave',
                'solicitacao_id' => $s->id, 'ocorrido_em' => now()->utc(), 'correlacao' => (string) Str::uuid(),
                'categoria' => 'outro', 'finalidade' => 'aviso_privado_recepcao',
                'intencoes' => json_encode($evento->intencoes), 'estado' => 'pendente', 'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->fail('UNIQUE(solicitacao,tipo) deveria recusar segundo evento.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // FK restrict: não remove solicitação referenciada pelo outbox.
        try {
            DB::transaction(fn () => DB::table('solicitacoes_atendimento')->where('id', $s->id)->delete());
            $this->fail('FK restrict deveria recusar exclusão.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // Replay pela mesma chave: mesmo protocolo/evento, sem duplicar (segunda conexão lógica via UNIQUE + releitura).
        $r2 = $servico->receber(['categoria' => 'duvida_geral', 'relato' => 'Relato PG secreto', 'contato' => 'lia@example.invalid'], $token, $chave);
        $this->assertSame($r['protocolo'], $r2['protocolo']);
        $this->assertSame(1, SolicitacaoAtendimento::query()->count());
        $this->assertSame(1, EventoOutbox::query()->count());
        $envelope = $servico->envelopePorProtocolo($r['protocolo']);
        $this->assertSame(['CG', 'SG'], array_column($envelope['intencoes'], 'papel'));
        $this->assertSame(2, count(array_unique(array_column($envelope['intencoes'], 'chave'))));
    }
}
