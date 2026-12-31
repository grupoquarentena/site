<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ManterConfiguracao;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\Configuracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\ReferenciaPublica;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExigePostgres;
use Tests\TestCase;

class ConfiguracaoPostgresTest extends TestCase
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
        $pessoa->nome_exibicao = 'Gestor Config PG';
        $pessoa->ativo = true;
        $pessoa->revisao = 1;
        $pessoa->save();
        $u = Usuario::query()->create([
            'pessoa_id' => $pessoa->id,
            'email' => 'gestor-config-pg@example.invalid',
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

    public function test_constraints_e_unicidade_no_postgres(): void
    {
        if (! $this->exigirPostgres()) {
            return;
        }
        $gestor = $this->gestor();
        $servico = app(ManterConfiguracao::class);
        $servico->salvar('nome_grupo', 'Grupo QuarenteNA', 0, $gestor);
        $ref = $servico->salvarReferencia('NA', 'https://na.org.br', 'publica', $gestor);

        // UNIQUE(chave, versao) e CHECKs por SQL direto.
        try {
            DB::transaction(fn () => DB::table('configuracoes')->insert([
                'chave' => 'nome_grupo',
                'versao' => 1,
                'valor_publicavel' => json_encode(['texto' => 'duplicada']),
                'autor_id' => $gestor->id,
                'criado_em' => now()->utc(),
            ]));
            $this->fail('UNIQUE(chave,versao) deveria recusar duplicata.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        try {
            DB::transaction(fn () => DB::table('configuracoes')->insert([
                'chave' => 'historia',
                'versao' => 0,
                'valor_publicavel' => json_encode(['texto' => 'x']),
                'autor_id' => $gestor->id,
                'criado_em' => now()->utc(),
            ]));
            $this->fail('CHECK versao >= 1 deveria recusar versao 0.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        foreach ([
            ['url' => 'http://na.org.br'],
            ['classificacao' => 'oculta'],
            ['revisao' => 0],
            ['rotulo' => ''],
        ] as $tentativa) {
            try {
                DB::transaction(fn () => DB::table('referencias_publicas')->where('id', $ref->id)->update($tentativa));
                $this->fail('Constraint deveria recusar: '.json_encode($tentativa));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, Configuracao::query()->count());
        $this->assertSame(1, ReferenciaPublica::query()->count());
    }

    public function test_rollback_de_trilha_e_conflito_de_versao_no_postgres(): void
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
                if (($dados['acao'] ?? null) === 'configuracao.salva') {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(ManterConfiguracao::class)->salvar('nome_grupo', 'X', 0, $gestor);
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, Configuracao::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        $servico = app(ManterConfiguracao::class);
        $servico->salvar('nome_grupo', 'Grupo QuarenteNA', 0, $gestor);
        $servico->salvar('nome_grupo', 'Grupo QuarenteNA', 1, $gestor);
        $this->assertSame(2, (int) Configuracao::query()->max('versao'));
        $this->assertSame(2, Auditoria::query()->where('acao', 'configuracao.salva')->count());
    }
}
