<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Reunioes\ManterAgenda;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\TipoReuniao;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class AgendaPostgresTest extends TestCase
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
        $pessoa->nome_exibicao = 'Gestor Agenda PG';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $u = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'gestor-agenda-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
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

    public function test_constraints_e_disputa_por_outra_conexao_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $servico = app(ManterAgenda::class);
        $tipo = $servico->criarTipo('Reunião diária', 'online', 'fechada', $gestor);
        $reuniao = $servico->criarReuniao('Grupo QuarenteNA', $tipo->id, [], $gestor);
        $encargo = Encargo::query()->where('codigo', 'RSG')->firstOrFail();
        $horario = $servico->criarHorario($reuniao->id, $encargo->id, 4, '20:00', '22:00', 'America/Bahia', $gestor);

        // Constraints por SQL direto.
        foreach ([
            fn () => DB::table('horarios_reuniao')->insert([
                'reuniao_id' => $reuniao->id, 'encargo_id' => $encargo->id, 'dia_semana' => 0,
                'inicio_local' => '20:00:00', 'fim_local' => '22:00:00', 'fuso' => 'America/Bahia',
                'ativo' => true, 'versao' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]),
            fn () => DB::table('horarios_reuniao')->insert([
                'reuniao_id' => $reuniao->id, 'encargo_id' => $encargo->id, 'dia_semana' => 4,
                'inicio_local' => '22:00:00', 'fim_local' => '20:00:00', 'fuso' => 'America/Bahia',
                'ativo' => true, 'versao' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]),
            fn () => DB::table('ocorrencias_reuniao')->insert([
                'horario_reuniao_id' => $horario->id, 'reuniao_id' => $reuniao->id, 'tipo_reuniao_id' => $tipo->id,
                'origem' => 'sql', 'data_local' => '2027-01-14', 'fuso' => 'America/Bahia',
                'inicio_utc' => '2027-01-14 23:00:00', 'fim_utc' => '2027-01-14 22:00:00',
                'estado' => 'ativa', 'versao' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]),
            fn () => DB::table('ocorrencias_reuniao')->insert([
                'horario_reuniao_id' => $horario->id, 'reuniao_id' => $reuniao->id, 'tipo_reuniao_id' => $tipo->id,
                'origem' => 'sql2', 'data_local' => '2027-01-14', 'fuso' => 'America/Bahia',
                'inicio_utc' => '2027-01-14 23:00:00', 'fim_utc' => '2027-01-15 01:00:00',
                'estado' => 'cancelada', 'motivo_cancelamento' => null, 'versao' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]),
            fn () => DB::table('tipos_reuniao')->insert([
                'nome' => 'Tipo inválido', 'formato' => 'holo', 'elegibilidade' => 'aberta',
                'ativo' => true, 'versao' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]),
        ] as $tentativa) {
            try {
                DB::transaction($tentativa);
                $this->fail('Constraint deveria recusar a escrita.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        // DELETE de tipo em uso é recusado (restrict).
        try {
            DB::transaction(fn () => DB::table('tipos_reuniao')->where('id', $tipo->id)->delete());
            $this->fail('FK restrict deveria recusar exclusão.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Unicidade efetiva no PostgreSQL: mesma origem lógica (horário, data, origem) não duplica,
        // inclusive após cancelamento; o serviço relê a linha existente.
        $o1 = $servico->obterOuCriarOcorrencia($horario->id, '2027-01-07');
        $this->assertSame($o1->id, $servico->obterOuCriarOcorrencia($horario->id, '2027-01-07')->id);
        try {
            DB::transaction(fn () => DB::table('ocorrencias_reuniao')->insert([
                'horario_reuniao_id' => $horario->id, 'reuniao_id' => $reuniao->id, 'tipo_reuniao_id' => $tipo->id,
                'origem' => 'recorrente', 'data_local' => '2027-01-07', 'fuso' => 'America/Bahia',
                'inicio_utc' => '2027-01-07 23:00:00', 'fim_utc' => '2027-01-08 01:00:00',
                'estado' => 'ativa', 'versao' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->fail('UNIQUE(horario,data,origem) deveria recusar duplicata.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $servico->cancelarOcorrencia($o1->id, 'Cancelada para teste', 1, $gestor);
        try {
            DB::transaction(fn () => DB::table('ocorrencias_reuniao')->insert([
                'horario_reuniao_id' => $horario->id, 'reuniao_id' => $reuniao->id, 'tipo_reuniao_id' => $tipo->id,
                'origem' => 'recorrente', 'data_local' => '2027-01-07', 'fuso' => 'America/Bahia',
                'inicio_utc' => '2027-01-07 23:00:00', 'fim_utc' => '2027-01-08 01:00:00',
                'estado' => 'ativa', 'versao' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->fail('UNIQUE deveria preservar a chave mesmo após cancelamento.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('cancelada', $servico->obterOuCriarOcorrencia($horario->id, '2027-01-07')->estado);
    }

    public function test_rollback_de_trilha_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'tipo_reuniao.criado') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(ManterAgenda::class)->criarTipo('Sem trilha PG', 'online', 'aberta', $gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, TipoReuniao::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        app(ManterAgenda::class)->criarTipo('Com trilha PG', 'online', 'aberta', $gestor);
        $this->assertSame(1, TipoReuniao::query()->count());
    }
}
