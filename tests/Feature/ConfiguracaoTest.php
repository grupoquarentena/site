<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ManterConfiguracao;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\Configuracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\ReferenciaPublica;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConfiguracaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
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
        $pessoa = $this->pessoa('Gestor Configuracao');
        $u = $this->conta($pessoa, 'gestor-conf-'.Str::random(4).'@example.invalid');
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

    public function test_acesso_negado_e_link_visivel_so_para_gestao(): void
    {
        $gestor = $this->gestor();
        $comum = $this->conta($this->pessoa('Pessoa Comum'), 'comum-conf@example.invalid');

        $this->get('/admin/configuracao')->assertRedirect(route('entrar.form'));
        $this->actingAs($comum)->get('/admin/configuracao')->assertForbidden();
        $this->actingAs($comum)->put('/admin/configuracao', [
            'chave' => 'nome_grupo',
            'valor' => 'Outro',
            'versao' => 0,
        ])->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'configuracao.acesso.negado', 'usuario_id' => $comum->id]);
        $this->assertSame(0, Configuracao::query()->count());

        $this->actingAs($gestor)->get('/admin')->assertOk()->assertSee('Configuração institucional');
        $this->actingAs($comum)->get('/admin')->assertOk()->assertDontSee('Configuração institucional');
    }

    public function test_salvar_texto_versiona_audita_e_previa_sanitizada(): void
    {
        $gestor = $this->gestor();
        $this->actingAs($gestor)->get('/admin/configuracao')->assertOk()->assertSee('Informação ainda não publicada.');

        $this->actingAs($gestor)->put('/admin/configuracao', [
            'chave' => 'nome_grupo',
            'valor' => 'Grupo QuarenteNA',
            'versao' => 0,
        ])->assertRedirect(route('admin.configuracao.index'));

        $config = Configuracao::query()->firstOrFail();
        $this->assertSame('nome_grupo', $config->chave);
        $this->assertSame(1, $config->versao);
        $this->assertSame(['texto' => 'Grupo QuarenteNA'], $config->valor_publicavel);
        $this->assertSame($gestor->id, $config->autor_id);
        $this->assertDatabaseHas('auditorias', ['acao' => 'configuracao.salva', 'entidade_id' => (string) $config->id]);
        $auditSalva = Auditoria::query()->where('acao', 'configuracao.salva')->firstOrFail();
        $this->assertStringNotContainsString('Grupo QuarenteNA', json_encode($auditSalva->depois_redigido));

        $this->actingAs($gestor)->get('/admin/configuracao')->assertOk()->assertSee('Grupo QuarenteNA')->assertSee('versão 1');
        $this->get('/')->assertOk()->assertSee('Grupo QuarenteNA');

        // Edição com versão obsoleta é rejeitada e a versão anterior permanece.
        $this->actingAs($gestor)->put('/admin/configuracao', [
            'chave' => 'nome_grupo',
            'valor' => 'Outro nome',
            'versao' => 0,
        ])->assertSessionHasErrors('valor');
        $this->assertSame('Grupo QuarenteNA', Configuracao::query()->orderByDesc('versao')->firstOrFail()->valor_publicavel['texto']);

        $this->actingAs($gestor)->put('/admin/configuracao', [
            'chave' => 'nome_grupo',
            'valor' => 'Grupo QuarenteNA',
            'versao' => 1,
        ])->assertRedirect();
        $this->assertSame(2, Configuracao::query()->max('versao'));

        // HTML/script e esquema ativo são rejeitados.
        foreach (['<script>alert(1)</script>', 'Texto com <b>tag</b>', 'ver javascript:alert(1)', 'link data:text/html,x'] as $malicioso) {
            $this->actingAs($gestor)->put('/admin/configuracao', [
                'chave' => 'conteudo_na',
                'valor' => $malicioso,
                'versao' => 0,
            ])->assertSessionHasErrors('valor');
        }
        $this->assertSame(0, Configuracao::query()->where('chave', 'conteudo_na')->count());

        $this->actingAs($gestor)->put('/admin/configuracao', [
            'chave' => 'conteudo_na',
            'valor' => 'Texto <b>',
            'versao' => 0,
        ])->assertSessionHasErrors('valor');

        $this->actingAs($gestor)->put('/admin/configuracao', [
            'chave' => 'chave_desconhecida',
            'valor' => 'x',
            'versao' => 0,
        ])->assertSessionHasErrors('chave');

        $this->actingAs($gestor)->put('/admin/configuracao', [
            'chave' => 'nome_grupo',
            'valor' => 'x',
            'versao' => 2,
            'papel' => 'root',
        ])->assertSessionHasErrors('papel');
    }

    public function test_referencias_publicas_validam_url_e_retiram_da_renderizacao_ao_revogar(): void
    {
        $gestor = $this->gestor();

        foreach ([
            'javascript:alert(1)',
            'http://na.org.br/virtual',
            'https://evil.example/virtual',
            'https://127.0.0.1/virtual',
            'https://localhost/virtual',
            'https://user@na.org.br/virtual',
            'https://na.org.br:8443/virtual',
            'https://na.org.br/virtual com espaço',
            'https://na.org.br/redirect?url=https://evil.example',
            'https://www.na.org.br/grupos?next=/admin',
        ] as $url) {
            $this->actingAs($gestor)->post('/admin/configuracao/referencias', [
                'rotulo' => 'Link',
                'url' => $url,
                'classificacao' => 'publica',
            ])->assertSessionHasErrors('url');
        }
        $this->assertSame(0, ReferenciaPublica::query()->count());

        $this->actingAs($gestor)->post('/admin/configuracao/referencias', [
            'rotulo' => 'Reuniões virtuais NA',
            'url' => 'https://na.org.br/virtual',
            'classificacao' => 'publica',
        ])->assertRedirect(route('admin.configuracao.index'));
        $this->actingAs($gestor)->post('/admin/configuracao/referencias', [
            'rotulo' => 'Reuniões presenciais NA',
            'url' => 'https://www.na.org.br/grupos',
            'classificacao' => 'publica',
        ])->assertRedirect();
        $this->actingAs($gestor)->post('/admin/configuracao/referencias', [
            'rotulo' => 'Documento interno',
            'url' => 'https://na.org.br/internal',
            'classificacao' => 'restrita',
        ])->assertRedirect();

        $publica = ReferenciaPublica::query()->where('rotulo', 'Reuniões virtuais NA')->firstOrFail();
        $this->assertSame($gestor->id, $publica->autor_id);
        $this->assertDatabaseHas('auditorias', ['acao' => 'referencia_publica.criada', 'entidade_id' => (string) $publica->id]);
        $auditRef = Auditoria::query()->where('acao', 'referencia_publica.criada')->firstOrFail();
        $this->assertStringNotContainsString('https://na.org.br/virtual', json_encode($auditRef->depois_redigido));
        $this->assertNotSame('https://na.org.br/virtual', DB::table('referencias_publicas')->where('id', $publica->id)->value('url'));

        $this->get('/')->assertOk()
            ->assertSee('Reuniões virtuais NA')
            ->assertSee('https://na.org.br/virtual')
            ->assertDontSee('Documento interno')
            ->assertDontSee('https://na.org.br/internal');

        // Revogação retira da próxima renderização pública imediatamente.
        $this->actingAs($gestor)->post('/admin/configuracao/referencias/'.$publica->id.'/revogar')
            ->assertRedirect(route('admin.configuracao.index'));
        $publica->refresh();
        $this->assertFalse($publica->ativa);
        $this->assertSame(2, $publica->revisao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'referencia_publica.revogada', 'entidade_id' => (string) $publica->id]);
        $this->get('/')->assertOk()->assertDontSee('Reuniões virtuais NA')
            ->assertDontSee('https://na.org.br/virtual');
        $this->actingAs($gestor)->get('/admin/configuracao')->assertOk()->assertSee('revogada');

        $this->actingAs($gestor)->post('/admin/configuracao/referencias/'.$publica->id.'/revogar')
            ->assertSessionHasErrors('referencia');
    }

    public function test_falha_de_trilha_reverte_e_autoridade_e_revalidada(): void
    {
        $gestor = $this->gestor();
        $servico = app(ManterConfiguracao::class);
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (in_array($dados['acao'] ?? null, ['configuracao.salva', 'referencia_publica.criada'], true)) {
                    throw new \RuntimeException('falha simulada de trilha');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(ManterConfiguracao::class)->salvar('nome_grupo', 'X', 0, $gestor);
            $this->fail('Falha de trilha deveria reverter a configuração.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, Configuracao::query()->count());

        try {
            app(ManterConfiguracao::class)->salvarReferencia('Link', 'https://na.org.br', 'publica', $gestor);
            $this->fail('Falha de trilha deveria reverter a referência.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $this->assertSame(0, ReferenciaPublica::query()->count());

        $servico = app(ManterConfiguracao::class);
        $servico->salvar('nome_grupo', 'Grupo QuarenteNA', 0, $gestor);
        $servico->salvarReferencia('NA', 'https://na.org.br', 'publica', $gestor);
        try {
            $servico->salvar('nome_grupo', 'Outro', 0, $gestor);
            $this->fail('Conflito esperado.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }

        // Revogada a autoridade (designação encerrada), o serviço nega novas mutações.
        $cg = DesignacaoServico::query()->where('pessoa_id', $gestor->pessoa_id)->firstOrFail();
        $cg->update(['status' => 'entregue']);
        try {
            $servico->salvar('nome_grupo', 'Sem autoridade', 1, $gestor->fresh());
            $this->fail('Autoridade revogada deveria negar.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, Configuracao::query()->count());
    }
}
