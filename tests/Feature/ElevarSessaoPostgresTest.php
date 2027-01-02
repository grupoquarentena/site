<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ElevarSessao;
use App\Funcionalidades\Identidade\PrepararCustodia;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Identidade\VerificarFatores;
use App\Models\Auditoria;
use App\Models\Pessoa;
use App\Models\SessaoElevada;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExigePostgres;
use Tests\Support\ProvaSintetica;
use Tests\TestCase;

class ElevarSessaoPostgresTest extends TestCase
{
    use ExigePostgres;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/elevacao-pg-'.Str::random(6));
        ProvaSintetica::configurar($this->dir);
        ProvaSintetica::prepararEstado($this->dir);
    }

    private function usuarioPreparado(): Usuario
    {
        $pessoa = new Pessoa;
        $pessoa->nome_exibicao = 'Custodiante Elev PG';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $u = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'elev-pg@example.invalid',
            'password' => 'uma-senha-segura',
            'ativo' => true,
        ]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        config([
            'identidade.custodia_habilitada' => true,
            'identidade.custodia_politica_versao' => 'D7-v1',
            'identidade.custodia_elegiveis' => [$u->email],
            'identidade.custodia_metodos_mfa' => ['totp_sintetico'],
            'identidade.custodia_prova_recuperacao_hash' => app(VerificarFatores::class)->hash('PROVA-PG'),
            'identidade.custodia_ensaio_recuperacao_ok' => true,
            'identidade.custodia_ttl_horas' => 2,
            'identidade.custodia_inatividade_dias' => 30,
            'identidade.elevacao_inatividade_minutos' => 15,
            'identidade.elevacao_segredo_institucional_hash' => app(VerificarFatores::class)->hash('SEGREDO-INST-PG'),
            'identidade.elevacao_max_tentativas' => 3,
        ]);
        app(PrepararCustodia::class)->preparar($u, 'cofre-pg', 'totp_sintetico', 'FATOR-PG-1', 'Custódia PG', true);

        return $u;
    }

    public function test_rollback_em_falha_de_trilha_nao_deixa_elevacao_utilizavel(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $u = $this->usuarioPreparado();
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'elevacao.aberta') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        $token = (string) Str::uuid();
        try {
            app(ElevarSessao::class)->elevar($u, $token, 'SEGREDO-INST-PG', 'FATOR-PG-1', 'Falha de trilha', true);
            $this->fail('Falha de trilha deveria reverter a elevação.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, SessaoElevada::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $this->assertNull(app(ElevarSessao::class)->contextoElevado($u, $token));

        // Retry após falha: eleva uma única vez e o token antigo não transfere poder.
        $nova = app(ElevarSessao::class)->elevar($u, $token, 'SEGREDO-INST-PG', 'FATOR-PG-1', 'Retomada', true);
        $this->assertNotNull($nova->id);
        $this->assertNotNull(app(ElevarSessao::class)->contextoElevado($u, $token));
        $this->assertNull(app(ElevarSessao::class)->contextoElevado($u, 'outro-token'));
        $this->assertSame(1, Auditoria::query()->where('acao', 'elevacao.aberta')->count());
    }

    public function test_constraints_de_elevacao_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $u = $this->usuarioPreparado();
        $agora = now()->utc()->format('Y-m-d H:i:s');
        $futuro = now()->utc()->addHour()->format('Y-m-d H:i:s');
        $base = [
            'usuario_id' => $u->id,
            'sessao_id' => hash('sha256', 'token-base'),
            'verificado_em' => $agora,
            'mfa_metodo' => 'totp_sintetico',
            'aberto_em' => $agora,
            'expira_em' => $futuro,
            'ultima_atividade_em' => $agora,
            'limite_inatividade_minutos' => 15,
            'justificativa' => 'Base',
            'politica_versao' => 'D7-v1',
            'versao_custodia' => 1,
            'versao_autenticacao' => 1,
            'revisao' => 1,
        ];
        $id = DB::table('sessoes_elevadas')->insertGetId($base);

        foreach ([
            ['revisao' => 0],
            ['expira_em' => $agora],
            ['encerrado_motivo' => 'invalido'],
        ] as $tentativa) {
            try {
                DB::transaction(fn () => DB::table('sessoes_elevadas')->where('id', $id)->update($tentativa));
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        try {
            DB::transaction(fn () => DB::table('sessoes_elevadas')->insert($base));
            $this->fail('sessao_id duplicado deveria ser recusado.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, SessaoElevada::query()->count());
    }
}
