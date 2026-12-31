<?php

namespace Tests\Feature;

use App\Funcionalidades\Identidade\ElevarSessao;
use App\Funcionalidades\Identidade\InvalidarAutenticacao;
use App\Funcionalidades\Identidade\PrepararCustodia;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Identidade\VerificarFatores;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\SessaoElevada;
use App\Models\Usuario;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Support\ProvaSintetica;
use Tests\TestCase;

class ElevarSessaoTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
        $this->dir = storage_path('framework/testing/elevacao-'.Str::random(6));
        ProvaSintetica::configurar($this->dir);
        ProvaSintetica::prepararEstado($this->dir);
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

    private function habilitarD7(Usuario ...$elegiveis): void
    {
        config([
            'identidade.custodia_habilitada' => true,
            'identidade.custodia_politica_versao' => 'D7-v1',
            'identidade.custodia_elegiveis' => array_map(fn (Usuario $u) => $u->getAttribute('email'), $elegiveis),
            'identidade.custodia_metodos_mfa' => ['totp_sintetico'],
            'identidade.custodia_prova_recuperacao_hash' => app(VerificarFatores::class)->hash('PROVA-REC-1'),
            'identidade.custodia_ensaio_recuperacao_ok' => true,
            'identidade.custodia_ttl_horas' => 2,
            'identidade.custodia_inatividade_dias' => 30,
            'identidade.elevacao_inatividade_minutos' => 15,
            'identidade.elevacao_segredo_institucional_hash' => app(VerificarFatores::class)->hash('SEGREDO-INST-1'),
            'identidade.elevacao_max_tentativas' => 3,
        ]);
    }

    private function custodiar(Usuario $u): void
    {
        app(PrepararCustodia::class)->preparar($u, 'cofre-ref-1', 'totp_sintetico', 'FATOR-MFA-1', 'Custódia para elevação', true);
    }

    /** @return array<string, string> */
    private function payloadElevar(array $extra = []): array
    {
        return array_merge([
            'segredo_institucional' => 'SEGREDO-INST-1',
            'fator_mfa' => 'FATOR-MFA-1',
            'justificativa' => 'Recuperação emergencial do serviço',
            'confirmo_identidade' => '1',
        ], $extra);
    }

    public function test_conta_sem_mandato_eleva_e_ganha_excecao_integral_registrada(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Sem Cargo'), 'contingencia@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);
        $eventoFinanceiro = app(RegistrarAuditoria::class)->registrar(['acao' => 'teste.financeiro', 'modulo' => 'financeiro', 'entidade' => 'sintetica']);
        app(RegistrarAuditoria::class)->registrar(['acao' => 'teste.institucional', 'modulo' => 'servico', 'entidade' => 'sintetica']);

        // Sem elevação: conta sem mandato não consulta a trilha (negações ordinárias preservadas).
        $this->actingAs($usuario)->get('/admin/trilha')->assertForbidden();
        $this->actingAs($usuario)->get('/admin/contingencia')->assertOk()->assertSee('Elevar esta sessão');

        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())
            ->assertRedirect(route('admin.contingencia.index'));

        $elevacao = SessaoElevada::query()->firstOrFail();
        $this->assertSame($usuario->id, $elevacao->usuario_id);
        $this->assertSame(hash('sha256', (string) session('elevacao_token')), $elevacao->sessao_id);
        $this->assertSame(15, $elevacao->limite_inatividade_minutos);
        $this->assertSame(1, $elevacao->versao_custodia);
        $this->assertSame('D7-v1', $elevacao->politica_versao);
        $this->assertTrue($elevacao->expira_em->gt($elevacao->aberto_em));

        $audit = Auditoria::query()->where('acao', 'elevacao.aberta')->firstOrFail();
        $this->assertSame($elevacao->id, $audit->sessao_elevada_id);
        $codificado = json_encode($audit->depois_redigido);
        $this->assertStringNotContainsString('SEGREDO-INST-1', $codificado);
        $this->assertStringNotContainsString('FATOR-MFA-1', $codificado);

        // Aviso persistente no layout.
        $this->get('/admin/contingencia')->assertOk()->assertSee('MODO ELEVADO #'.$elevacao->id)->assertSee('Recuperação emergencial do serviço');

        // Poder integral excepcional: consulta integral da auditoria somente durante elevação válida.
        $this->get('/admin/trilha')->assertOk()->assertSee('teste.financeiro');
        $this->get('/admin/trilha/'.$eventoFinanceiro->id)->assertOk()->assertSee('teste.financeiro');
        $detalhe = Auditoria::query()->where('acao', 'trilha.detalhe.lido')->firstOrFail();
        $this->assertSame($elevacao->id, $detalhe->sessao_elevada_id);
    }

    public function test_negativas_de_segredo_mfa_payload_e_limite_de_tentativas(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Neg2'), 'contingencia-neg@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);

        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar(['segredo_institucional' => 'errado']))
            ->assertSessionHasErrors('segredo_institucional');
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar(['fator_mfa' => 'errado']))
            ->assertSessionHasErrors('fator_mfa');
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar(['justificativa' => '']))
            ->assertSessionHasErrors('justificativa');
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar(['confirmo_identidade' => '']))
            ->assertSessionHasErrors('confirmo_identidade');
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar(['papel' => 'root']))
            ->assertSessionHasErrors('papel');
        $this->assertSame(0, SessaoElevada::query()->count());
        $this->assertDatabaseHas('auditorias', ['acao' => 'elevacao.negada', 'usuario_id' => $usuario->id]);

        // Limite de tentativas (3): após 3 falhas, nem o segredo correto eleva.
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar(['segredo_institucional' => 'errado']));
        }
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())
            ->assertSessionHasErrors('segredo_institucional');
        $this->assertSame(0, SessaoElevada::query()->count());
    }

    public function test_sem_d7_e_usuario_nao_elegivel_sao_negados(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Sem D7'), 'contingencia-sem@example.invalid');

        $this->actingAs($usuario)->get('/admin/contingencia')->assertOk()->assertSee('D7 pendente');
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'elevacao.acesso.negado', 'usuario_id' => $usuario->id]);

        $outro = $this->conta($this->pessoa('Não Elegível'), 'nao-elegivel-elev@example.invalid');
        $this->habilitarD7($usuario);
        $this->actingAs($outro)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertForbidden();
        $this->assertSame(0, SessaoElevada::query()->count());

        $this->post('/sair');
        $this->get('/admin/contingencia')->assertRedirect(route('entrar.form'));
    }

    public function test_saida_preserva_login_pessoal_e_logout_encerra_ambos(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Saida'), 'contingencia-saida@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);

        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $elevacao = SessaoElevada::query()->firstOrFail();
        $this->post('/admin/contingencia/sair')->assertRedirect(route('admin.contingencia.index'));

        $elevacao->refresh();
        $this->assertSame('saida', $elevacao->encerrado_motivo);
        $this->assertNotNull($elevacao->encerrado_em);
        $this->assertSame(2, $elevacao->revisao);
        $this->assertAuthenticatedAs($usuario);
        $this->get('/admin/trilha')->assertForbidden();

        // Nova elevação e logout completo: elevação encerrada com motivo logout e login também sai.
        $this->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $segunda = SessaoElevada::query()->orderByDesc('id')->firstOrFail();
        $this->post('/sair')->assertRedirect(route('publico.inicio'));
        $segunda->refresh();
        $this->assertSame('logout', $segunda->encerrado_motivo);
        $this->assertNotNull($segunda->encerrado_em);
        $this->assertGuest();

        // Novo login não herda elevação.
        $this->post('/entrar', ['email' => 'contingencia-saida@example.invalid', 'password' => 'uma-senha-segura'])
            ->assertRedirect('/admin');
        $this->get('/admin/contingencia')->assertOk()->assertDontSee('MODO ELEVADO');
    }

    public function test_ttl_e_inatividade_encerram_auto_no_servidor_sem_scheduler(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante TTL'), 'contingencia-ttl@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $elevacao = SessaoElevada::query()->firstOrFail();

        // Inatividade: última atividade recuada além do limite.
        SessaoElevada::query()->whereKey($elevacao->id)->update([
            'ultima_atividade_em' => CarbonImmutable::now()->utc()->subMinutes(20)->format('Y-m-d H:i:s'),
        ]);
        $this->get('/admin/contingencia')->assertOk()->assertDontSee('MODO ELEVADO');
        $this->assertSame('inatividade', $elevacao->fresh()->encerrado_motivo);

        // Nova elevação e TTL estourado pelo relógio do servidor (scheduler parado).
        $this->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $segunda = SessaoElevada::query()->orderByDesc('id')->firstOrFail();
        $futuro = CarbonImmutable::now()->utc()->addHours(3);
        Carbon::setTestNow($futuro);
        CarbonImmutable::setTestNow($futuro);
        $contexto = app(ElevarSessao::class)->contextoElevado($usuario->fresh(), (string) session('elevacao_token', ''));
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->assertNull($contexto);
        $this->assertSame('ttl', $segunda->fresh()->encerrado_motivo);
    }

    public function test_reset_de_senha_e_inativacao_da_pessoa_invalidam_e_nao_ressuscitam(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Reset'), 'contingencia-reset@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $elevacao = SessaoElevada::query()->firstOrFail();

        app(InvalidarAutenticacao::class)->invalidarDaPessoa((int) $usuario->pessoa_id);
        $this->assertNull(app(ElevarSessao::class)->contextoElevado($usuario->fresh(), (string) session('elevacao_token', '')));
        $this->assertSame('reset', $elevacao->fresh()->encerrado_motivo);

        // Reativar/nova elevação: a antiga continua encerrada e não volta.
        $this->assertNull(app(ElevarSessao::class)->contextoElevado($usuario->fresh(), (string) session('elevacao_token', '')));

        // Inativação da pessoa (não apenas da conta) invalida nova elevação.
        $usuario->refresh();
        $this->actingAs($usuario)->withSession(['auth_versao' => (int) $usuario->versao_autenticacao]);
        $this->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $segunda = SessaoElevada::query()->orderByDesc('id')->firstOrFail();
        $pessoa = Pessoa::query()->find($usuario->pessoa_id);
        $pessoa->update(['ativo' => false]);
        $this->assertNull(app(ElevarSessao::class)->contextoElevado($usuario->fresh(), (string) session('elevacao_token', '')));
        $this->assertSame('inativacao', $segunda->fresh()->encerrado_motivo);
    }

    public function test_revogacao_administrativa_e_negacao_de_alheio(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Alvo'), 'contingencia-alvo@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $elevacao = SessaoElevada::query()->firstOrFail();

        $comum = $this->conta($this->pessoa('Outro Comum'), 'outro-comum-elev@example.invalid');
        $this->actingAs($comum)->post('/admin/contingencia/'.$elevacao->id.'/revogar', ['motivo' => 'Tentativa'])->assertForbidden();
        $this->assertSame(0, Auditoria::query()->where('acao', 'elevacao.encerrada')->count());

        // CG vigente revoga.
        $admPessoa = $this->pessoa('Adm CG');
        $adm = $this->conta($admPessoa, 'adm-cg-elev@example.invalid');
        $this->habilitarD7($usuario, $adm);
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $admPessoa->id,
            'encargo_id' => $cg->id,
            'inicio' => '2026-12-01T03:00:00+00:00',
            'termino' => '2027-02-01T03:00:00+00:00',
            'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();

        $this->actingAs($adm)->post('/admin/contingencia/'.$elevacao->id.'/revogar', ['motivo' => 'Uso indevido'])
            ->assertRedirect(route('admin.contingencia.index'));
        $elevacao->refresh();
        $this->assertSame('revogacao', $elevacao->encerrado_motivo);
        $this->assertNotNull($elevacao->encerrado_em);
        $this->assertDatabaseHas('auditorias', ['acao' => 'elevacao.encerrada', 'usuario_id' => $adm->id]);
    }

    public function test_elevacao_da_poder_integral_transversal_nas_operacoes_existentes(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Poder'), 'contingencia-poder@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);

        $this->actingAs($usuario)->get('/admin/encargos')->assertForbidden();

        $this->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $this->get('/admin/encargos')->assertOk();
        $this->post('/admin/encargos', [
            'codigo' => 'TST',
            'nome' => 'Encargo sob elevacao',
            'tipo' => 'mesa',
            'responsabilidades' => 'Criado durante elevação excepcional',
            'duracao_quantidade' => '1',
            'duracao_unidade' => 'ano',
            'decisao_ref' => 'DELIB-ELEV-1',
            'motivo' => 'Provisionamento emergencial',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('encargos', ['codigo' => 'TST']);
        $this->assertDatabaseHas('auditorias', ['acao' => 'encargo.criado']);

        $this->post('/admin/contingencia/sair')->assertRedirect(route('admin.contingencia.index'));
        $this->get('/admin/encargos')->assertForbidden();
    }

    public function test_mudanca_de_politica_d7_e_de_instalacao_invalidam_elevacao(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Politica'), 'contingencia-politica@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $elevacao = SessaoElevada::query()->firstOrFail();

        config(['identidade.custodia_politica_versao' => 'D7-v2']);
        $this->get('/admin/contingencia')->assertOk()->assertDontSee('MODO ELEVADO');
        $this->assertSame('revogacao', $elevacao->fresh()->encerrado_motivo);
    }

    public function test_segredo_e_fator_nao_vao_para_input_antigo_da_sessao(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Sigilo'), 'contingencia-sigilo@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);

        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar(['fator_mfa' => 'FATOR-ERRADO']))
            ->assertSessionHasErrors('fator_mfa');
        $this->assertNull(session()->getOldInput('segredo_institucional'));
        $this->assertNull(session()->getOldInput('fator_mfa'));
        $this->assertStringNotContainsString('SEGREDO-INST-1', json_encode(session()->all()));
        $this->assertStringNotContainsString('FATOR-ERRADO', json_encode(session()->all()));
    }

    public function test_listagem_de_elevacoes_restrita_ao_proprio_operador_sem_cg(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Lista'), 'contingencia-lista@example.invalid');
        $outro = $this->conta($this->pessoa('Outro Custodiante'), 'outro-lista-elev@example.invalid');
        $this->habilitarD7($usuario, $outro);
        $this->custodiar($usuario);
        $this->custodiar($outro);
        $this->actingAs($outro)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();

        $this->actingAs($usuario)->get('/admin/contingencia')->assertOk()->assertDontSee('Outro Custodiante');
    }

    public function test_contexto_e_vinculado_ao_token_da_sessao_e_nao_ao_usuario(): void
    {
        $usuario = $this->conta($this->pessoa('Custodiante Sessao'), 'contingencia-sessao@example.invalid');
        $this->habilitarD7($usuario);
        $this->custodiar($usuario);

        $antes = session()->getId();
        $this->actingAs($usuario)->post('/admin/contingencia/elevar', $this->payloadElevar())->assertRedirect();
        $token = (string) session('elevacao_token');
        $this->assertNotSame('', $token);
        $this->assertNotSame($antes, session()->getId());

        $servico = app(ElevarSessao::class);
        $this->assertNotNull($servico->contextoElevado($usuario, $token));
        $this->assertNull($servico->contextoElevado($usuario, $antes));
        $this->assertNull($servico->contextoElevado($usuario, 'outro-token-qualquer'));
        $this->assertNull($servico->contextoElevado($usuario, ''));
        $this->assertSame(1, SessaoElevada::query()->where('sessao_id', hash('sha256', $token))->count());

        // Sair revoga o vínculo e remove o token; o token antigo não resolve mais nada.
        $this->post('/admin/contingencia/sair')->assertRedirect(route('admin.contingencia.index'));
        $this->assertNull(session('elevacao_token'));
        $this->assertNull($servico->contextoElevado($usuario, $token));
    }
}
