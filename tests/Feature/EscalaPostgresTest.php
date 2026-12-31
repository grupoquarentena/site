<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Reunioes\ManterAgenda;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Funcionalidades\Servico\GerirEscala;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\EscalaReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class EscalaPostgresTest extends TestCase
{
    use ExigePostgres;

    private Usuario $gestor;

    private DesignacaoServico $dLia;

    private DesignacaoServico $dRui;

    private OcorrenciaReuniao $ocorrencia;

    protected function setUp(): void
    {
        parent::setUp();
        $agora = CarbonImmutable::parse('2026-12-31 20:30:00', 'America/Bahia');
        Carbon::setTestNow($agora);
        CarbonImmutable::setTestNow($agora);
        app(CatalogoEncargos::class)->garantir();

        $gp = new Pessoa;
        $gp->nome_exibicao = 'Gestor Escala PG';
        $gp->ativo = true;
        $gp->revisao = 1;
        $gp->save();
        $this->gestor = Usuario::query()->create([
            'pessoa_id' => $gp->id, 'email' => 'gestor-escala-pg@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true,
        ]);
        $this->gestor->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $gp->id, 'encargo_id' => $cg->id, 'inicio' => '2026-11-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        $rsg = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $this->dLia = $this->designar('Lia PG', 'lia-pg@example.invalid', $rsg);
        $this->dRui = $this->designar('Rui PG', 'rui-pg@example.invalid', $rsg);

        $agenda = app(ManterAgenda::class);
        $tipo = $agenda->criarTipo('Reunião diária', 'online', 'fechada', $this->gestor);
        $reuniao = $agenda->criarReuniao('Grupo QuarenteNA', $tipo->id, [], $this->gestor);
        $horario = $agenda->criarHorario($reuniao->id, $rsg->id, $agora->dayOfWeekIso, '20:00', '22:00', 'America/Bahia', $this->gestor);
        $this->ocorrencia = $agenda->obterOuCriarOcorrencia($horario->id, $agora->format('Y-m-d'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function designar(string $nome, string $email, Encargo $encargo): DesignacaoServico
    {
        $p = new Pessoa;
        $p->nome_exibicao = $nome;
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();
        $u = Usuario::query()->create(['pessoa_id' => $p->id, 'email' => $email, 'password' => 'uma-senha-segura', 'ativo' => true]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $p->id, 'encargo_id' => $encargo->id, 'inicio' => '2026-11-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        return $d;
    }

    public function test_constraints_unicidade_parcial_e_rollback_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $servico = app(GerirEscala::class);

        // Falha de trilha reverte as duas linhas.
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'escala_reuniao.criada') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(GerirEscala::class)->escalar($this->ocorrencia->id, $this->dLia->id, $this->dRui->id, 'APT-1', 'APT-2', 'Teste', $this->gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, EscalaReuniao::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $servico = app(GerirEscala::class);

        $servico->escalar($this->ocorrencia->id, $this->dLia->id, $this->dRui->id, 'APT-1', 'APT-2', 'Escala base', $this->gestor);
        $this->assertSame(2, EscalaReuniao::query()->count());
        $uLia = Usuario::query()->where('pessoa_id', $this->dLia->pessoa_id)->firstOrFail();

        // Constraints por SQL direto.
        $base = [
            'ocorrencia_id' => $this->ocorrencia->id, 'designacao_servico_id' => $this->dLia->id, 'pessoa_id' => $this->dLia->pessoa_id,
            'usuario_id' => $uLia->id, 'funcao' => 'fala', 'aptidao_ref' => 'APT-X',
            'inicio_utc' => '2026-12-31 23:00:00+00', 'fim_utc' => '2027-01-01 01:00:00+00',
            'autor_id' => $this->gestor->id, 'motivo' => 'Teste SQL', 'versao' => 1,
            'registrada_em' => '2026-12-31 23:30:00+00', 'created_at' => now(), 'updated_at' => now(),
        ];
        $tentativas = [
            ['funcao' => 'outro'] + $base,
            ['fim_utc' => '2026-12-31 22:00:00+00'] + $base,
            ['aptidao_ref' => ''] + $base,
            ['versao' => 0] + $base,
            // UNIQUE parcial: segunda pessoa ativa na mesma função.
            array_merge($base, ['designacao_servico_id' => $this->dRui->id, 'pessoa_id' => $this->dRui->pessoa_id]),
        ];
        foreach ($tentativas as $t) {
            try {
                DB::transaction(fn () => DB::table('escalas_reuniao')->insert($t));
                $this->fail('Constraint deveria recusar: '.json_encode(array_intersect_key($t, array_flip(['funcao', 'fim_utc', 'aptidao_ref', 'versao', 'pessoa_id']))));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        // UNIQUE parcial pessoa: mesma pessoa do chat ocupando fala ativa.
        try {
            DB::transaction(fn () => DB::table('escalas_reuniao')->insert(array_merge($base, ['funcao' => 'fala', 'designacao_servico_id' => $this->dRui->id, 'pessoa_id' => $this->dRui->pessoa_id])));
            $this->fail('Mesma pessoa em duas funções ativas deveria falhar.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // Histórico livre: várias linhas substituídas na mesma função são permitidas.
        $hist = array_merge($base, ['substituida_em' => '2026-12-31 23:10:00+00', 'versao' => 2]);
        try {
            DB::transaction(function () use ($hist): void {
                DB::table('escalas_reuniao')->insert($hist);
                DB::table('escalas_reuniao')->insert(array_merge($hist, ['versao' => 3, 'motivo' => 'Histórico 2']));
            });
            $this->addToAssertionCount(1);
        } catch (QueryException) {
            $this->fail('Histórico substituído deveria ser livre (índice parcial).');
        }

        // Trigger de integridade: usuario de outra pessoa e designação de outra pessoa são recusados por SQL direto.
        $uRui = Usuario::query()->where('pessoa_id', $this->dRui->pessoa_id)->firstOrFail();
        foreach ([
            array_merge($base, ['funcao' => 'fala', 'usuario_id' => $uRui->id, 'substituida_em' => '2026-12-31 23:05:00+00']),
            array_merge($base, ['funcao' => 'fala', 'designacao_servico_id' => $this->dRui->id, 'substituida_em' => '2026-12-31 23:06:00+00']),
        ] as $t) {
            try {
                DB::transaction(fn () => DB::table('escalas_reuniao')->insert($t));
                $this->fail('Trigger de integridade deveria recusar vínculo cruzado.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        // FK restrict: não remove pessoa/ocorrência referenciadas.
        try {
            DB::transaction(fn () => DB::table('pessoas')->where('id', $this->dLia->pessoa_id)->delete());
            $this->fail('FK restrict deveria recusar exclusão de pessoa.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // Duas gravações da mesma função na mesma ocorrência: serviço nega com releitura obrigatória.
        try {
            $servico->escalar($this->ocorrencia->id, $this->dLia->id, $this->dRui->id, 'APT-1', 'APT-2', 'Repetida', $this->gestor);
            $this->fail('Escala repetida deveria falhar.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(2, EscalaReuniao::query()->where('ocorrencia_id', $this->ocorrencia->id)->whereNull('substituida_em')->count());
    }
}
