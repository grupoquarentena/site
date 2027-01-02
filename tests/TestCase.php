<?php

namespace Tests;

use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase {
        migrateFreshUsing as protected defaultMigrateFreshUsing;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $instante = Carbon::parse('2027-01-01 12:00:00', 'UTC');
        Carbon::setTestNow($instante);
        CarbonImmutable::setTestNow($instante);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    protected function migrateFreshUsing(): array
    {
        $options = $this->defaultMigrateFreshUsing();
        if ((getenv('QUARENTENA_TEST_SCHEMA') ?: 'direct') === 'direct') {
            $path = database_path('schema/.quarentena-sem-snapshot.sql');
            if (file_exists($path)) {
                throw new \RuntimeException('O caminho de exclusão do snapshot deve permanecer inexistente.');
            }
            $options['--schema-path'] = $path;
        }

        return $options;
    }

    /** Emula o login real gravando a versão de autenticação na sessão (middleware falha fechado sem ela). */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $retorno = parent::actingAs($user, $guard);
        if ($user instanceof Usuario) {
            $this->withSession(['auth_versao' => (int) $user->versao_autenticacao]);
        }

        return $retorno;
    }
}
