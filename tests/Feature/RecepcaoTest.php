<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ReceberSolicitacao;
use App\Funcionalidades\Comunicacao\RecepcaoIndisponivelException;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Servico\CatalogoEncargos;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\EventoOutbox;
use App\Models\Pessoa;
use App\Models\SolicitacaoAtendimento;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecepcaoTest extends TestCase
{
    private Usuario $gestor;

    private ReceberSolicitacao $servico;

    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
        config(['recepcao.habilitavel' => true, 'recepcao.rate_limit_por_minuto' => 50]);
        $p = new Pessoa;
        $p->nome_exibicao = 'Gestor Recepcao';
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();
        $this->gestor = Usuario::query()->create([
            'pessoa_id' => $p->id, 'email' => 'gestor-recepcao@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true,
        ]);
        $this->gestor->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        $cg = Encargo::query()->where('codigo', 'CG')->firstOrFail();
        $d = DesignacaoServico::query()->create([
            'pessoa_id' => $p->id, 'encargo_id' => $cg->id, 'inicio' => '2026-12-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo',
        ]);
        $d->forceFill(['revisao' => 1])->save();
        $this->servico = app(ReceberSolicitacao::class);
        $this->servico->definirHabilitacao(true, 0, 'Habilitação sintética homologada para teste', $this->gestor);
    }

    /** @param array<string, mixed> $extra */
    private function enviar(array $extra = [], ?string $chave = null): TestResponse
    {
        if (session('recepcao_contexto') === null) {
            $this->get('/fale-conosco')->assertOk();
        }

        return $this->post('/fale-conosco', array_merge([
            'categoria' => 'duvida_geral',
            'assunto' => 'Dúvida',
            'relato' => 'Relato sintético de teste com conteúdo livre.',
            'contato' => 'lia@example.invalid',
            'chave_submissao' => $chave ?? (string) session('recepcao_chave_submissao'),
        ], $extra));
    }

    private function protocoloDe(TestResponse $resposta): string
    {
        preg_match('/Protocolo: (QNA-[0-9]{8}-[A-Z0-9]{10})/', (string) $resposta->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? null, 'Protocolo não encontrado na resposta.');

        return $m[1];
    }

    public function test_recepcao_confirmada_apos_commit_com_protocolo_cifra_e_outbox_duplo(): void
    {
        $antes = Auditoria::query()->count();
        $resposta = $this->enviar(['relato' => 'Relato sensível XYZ com endereço Rua Kit 123, contato Lia.', 'assunto' => 'Assunto sigiloso ABC']);
        $resposta->assertOk();
        $this->assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));
        $resposta->assertSee('Solicitação registrada')->assertSee('Guarde este protocolo')->assertSee('não significa que houve resposta');
        $this->assertStringContainsString('no-store', (string) $this->get('/fale-conosco')->headers->get('Cache-Control'));
        $protocolo = $this->protocoloDe($resposta);

        $this->assertSame(1, SolicitacaoAtendimento::query()->count());
        $s = SolicitacaoAtendimento::query()->firstOrFail();
        $this->assertSame($protocolo, $s->protocolo);
        $this->assertSame('recebida', $s->estado);
        $this->assertSame(1, $s->versao);
        $this->assertSame('duvida_geral', $s->categoria);
        $this->assertSame('Relato sensível XYZ com endereço Rua Kit 123, contato Lia.', $s->relato_cifrado);
        $this->assertSame('Assunto sigiloso ABC', $s->assunto_cifrado);
        $this->assertSame('lia@example.invalid', $s->contato_cifrado);

        // Em repouso, nada do conteúdo original aparece em claro no banco.
        $bruto = (array) DB::table('solicitacoes_atendimento')->where('id', $s->id)->first();
        $tudo = json_encode($bruto, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Relato sensível XYZ', $tudo);
        $this->assertStringNotContainsString('Assunto sigiloso ABC', $tudo);
        $this->assertStringNotContainsString('lia@example.invalid', $tudo);
        $this->assertStringNotContainsString('Rua Kit 123', $tudo);

        // Outbox: um evento pendente com duas intenções distintas e estáveis (CG e SG), sem conteúdo original.
        $this->assertSame(1, EventoOutbox::query()->count());
        $evento = EventoOutbox::query()->firstOrFail();
        $this->assertSame(ReceberSolicitacao::TIPO_EVENTO, $evento->tipo);
        $this->assertSame('1.0', $evento->versao_contrato);
        $this->assertSame('pendente', $evento->estado);
        $this->assertSame('duvida_geral', $evento->categoria);
        $this->assertSame('aviso_privado_recepcao', $evento->finalidade);
        $this->assertSame($s->id, $evento->solicitacao_id);
        $intencoes = $evento->intencoes;
        $this->assertCount(2, $intencoes);
        $this->assertSame(['CG', 'SG'], array_column($intencoes, 'papel'));
        $this->assertCount(2, array_unique(array_column($intencoes, 'chave')));
        $this->assertStringNotContainsString('Relato sensível', json_encode($intencoes, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('lia@example.invalid', json_encode($intencoes));
        $this->assertStringNotContainsString('enviado', json_encode($evento->toArray()));

        // Trilha pública redigida (sem conteúdo/contato) na mesma transação.
        $audit = Auditoria::query()->where('acao', 'solicitacao.recebida')->firstOrFail();
        $this->assertNull($audit->usuario_id);
        $this->assertSame('publico', $audit->ator_tipo);
        $this->assertSame('publico', $audit->origem);
        $this->assertNull($audit->ip_origem);
        $this->assertNull($audit->user_agent);
        $json = json_encode($audit->depois_redigido, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Relato sensível', $json);
        $this->assertStringNotContainsString('Assunto sigiloso', $json);
        $this->assertStringNotContainsString('lia@example.invalid', $json);
        $this->assertStringContainsString($protocolo, $json);
        $this->assertSame($antes + 1, Auditoria::query()->count());

        // Contrato produtor reabrível sem consumidor, com mesmas chaves/obrigação de aviso para CG e SG.
        $envelope = $this->servico->envelopePorProtocolo($protocolo);
        $this->assertSame($protocolo, $envelope['protocolo']);
        $this->assertSame('pendente', $envelope['estado']);
        $this->assertSame(['CG', 'SG'], array_column($envelope['intencoes'], 'papel'));
        $this->assertStringNotContainsString('Relato sensível', json_encode($envelope, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('entregue', json_encode($envelope));
        $this->assertSame($envelope['chave_evento'], $this->servico->envelopePorProtocolo($protocolo)['chave_evento']);
    }

    public function test_reenvio_duplo_clique_mesmo_protocolo_e_divergencia_conflita_e_outro_visitante_nao_ve(): void
    {
        $this->get('/fale-conosco')->assertOk();
        $chaveOriginal = (string) session('recepcao_chave_submissao');
        $primeira = $this->enviar([], $chaveOriginal);
        $protocolo = $this->protocoloDe($primeira);

        // Mesmo contexto + mesma chave + mesmo conteúdo (resposta perdida/duplo clique): mesmo protocolo, sem duplicar.
        $segunda = $this->enviar([], $chaveOriginal);
        $segunda->assertOk()->assertSee($protocolo)->assertSee('Protocolo: '.$protocolo);
        $this->assertSame(1, SolicitacaoAtendimento::query()->count());
        $this->assertSame(1, EventoOutbox::query()->count());
        $this->assertSame(1, Auditoria::query()->where('acao', 'solicitacao.recebida')->count());

        // Mesma chave com conteúdo divergente: conflito, sem sobrescrever.
        $divergente = $this->enviar(['relato' => 'Outro relato completamente diferente'], $chaveOriginal);
        $divergente->assertRedirect(route('publico.faleconosco'));
        $divergente->assertSessionHasErrors('relato');
        $this->assertSame(1, SolicitacaoAtendimento::query()->count());
        $this->assertSame('Relato sintético de teste com conteúdo livre.', SolicitacaoAtendimento::query()->firstOrFail()->relato_cifrado);

        // Outro visitante (novo contexto) usando a mesma chave bruta não recupera o recibo/dados do primeiro.
        $chaveAntiga = $chaveOriginal;
        $this->flushSession();
        $this->get('/fale-conosco')->assertOk();
        $this->post('/fale-conosco', [
            'categoria' => 'outro', 'assunto' => 'Assunto do segundo', 'relato' => 'Relato do segundo visitante',
            'contato' => '', 'chave_submissao' => $chaveAntiga,
        ])->assertOk()->assertDontSee($protocolo);
        $this->assertSame(2, SolicitacaoAtendimento::query()->count());
        $this->assertSame(2, EventoOutbox::query()->count());

        // Serviço direto: conflito de conteúdo e replay idempotente.
        $token = (string) Str::uuid();
        $chave = (string) Str::uuid();
        $r1 = $this->servico->receber(['categoria' => 'outro', 'relato' => 'X1'], $token, $chave);
        $r2 = $this->servico->receber(['categoria' => 'outro', 'relato' => 'X1'], $token, $chave);
        $this->assertSame($r1['protocolo'], $r2['protocolo']);
        $this->assertTrue($r2['reutilizada']);
        try {
            $this->servico->receber(['categoria' => 'outro', 'relato' => 'X2'], $token, $chave);
            $this->fail('Conteúdo divergente deveria conflitar.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_habilitacao_gates_post_direto_e_controle_admin(): void
    {
        $pc = new Pessoa;
        $pc->nome_exibicao = 'Comum Recepcao';
        $pc->ativo = true;
        $pc->revisao = 1;
        $pc->save();
        $comum = Usuario::query()->create(['pessoa_id' => $pc->id, 'email' => 'comum-recepcao@example.invalid', 'password' => 'x', 'ativo' => true]);
        $comum->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        $this->get('/admin/atendimento/recepcao')->assertRedirect(route('entrar.form'));
        $this->actingAs($comum)->get('/admin/atendimento/recepcao')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'recepcao.acesso.negado', 'usuario_id' => $comum->id]);

        $this->actingAs($this->gestor)->get('/admin/atendimento/recepcao')->assertOk()->assertSee('habilitada')->assertSee('versão 1');

        // Desabilitação autorizada e auditada; POST direto desabilitado não cria nada e mostra indisponibilidade.
        $this->actingAs($this->gestor)->put('/admin/atendimento/recepcao', [
            'habilitada' => '0', 'versao' => 1, 'motivo' => 'Pausa operacional',
        ])->assertRedirect(route('admin.recepcao.index'));
        $this->assertDatabaseHas('auditorias', ['acao' => 'recepcao.habilitacao_alterada']);
        $this->assertFalse($this->servico->habilitada());
        $this->get('/fale-conosco')->assertOk()->assertSee('Recepção de solicitações desabilitada');
        $res = $this->enviar();
        $res->assertStatus(503)->assertSee('Recepção de solicitações desabilitada');
        $this->assertSame(0, SolicitacaoAtendimento::query()->count());

        // Versão obsoleta recusa.
        $this->actingAs($this->gestor)->put('/admin/atendimento/recepcao', [
            'habilitada' => '1', 'versao' => 1, 'motivo' => 'Reabilitar',
        ])->assertSessionHasErrors('recepcao');
        $this->assertFalse($this->servico->habilitada());

        // Sem homologação (habilitavel=false), habilitar é recusado; desabilitar continua possível.
        config(['recepcao.habilitavel' => false]);
        $this->actingAs($this->gestor)->put('/admin/atendimento/recepcao', [
            'habilitada' => '1', 'versao' => 2, 'motivo' => 'Tentativa sem gates',
        ])->assertSessionHasErrors('recepcao');
        $this->assertSame(2, $this->servico->estadoHabilitacao()['versao']);
        $this->assertFalse($this->servico->habilitada());
        $this->get('/fale-conosco')->assertOk()->assertSee('Pendência de homologação');
        try {
            $this->servico->receber(['categoria' => 'outro', 'relato' => 'Sem gate'], (string) Str::uuid(), (string) Str::uuid());
            $this->fail('Recepção desabilitada deveria recusar.');
        } catch (RecepcaoIndisponivelException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_validacao_sem_flash_de_texto_livre_limites_proibidos_e_rate_limit(): void
    {
        $this->get('/fale-conosco')->assertOk();
        $chave = (string) session('recepcao_chave_submissao');

        $this->post('/fale-conosco', ['categoria' => 'duvida_geral', 'relato' => '', 'chave_submissao' => $chave])
            ->assertSessionHasErrors('relato');
        $this->assertNull(session()->getOldInput('relato'));

        $this->post('/fale-conosco', [
            'categoria' => 'duvida_geral', 'relato' => 'Texto secreto', 'contato' => 'contato-invalido',
            'chave_submissao' => $chave,
        ])->assertSessionHasErrors('contato'); // validação de formato do contato acontece no domínio
        $this->assertNull(session()->getOldInput('relato'));
        $this->assertNull(session()->getOldInput('contato'));

        $this->post('/fale-conosco', [
            'categoria' => 'duvida_geral', 'relato' => str_repeat('a', 4001), 'chave_submissao' => $chave,
        ])->assertSessionHasErrors('relato');

        $this->post('/fale-conosco', [
            'categoria' => 'duvida_geral', 'relato' => 'ok', 'assunto' => str_repeat('b', 121), 'chave_submissao' => $chave,
        ])->assertSessionHasErrors('assunto');

        $this->post('/fale-conosco', [
            'categoria' => 'duvida_geral', 'relato' => 'ok', 'alvo_tipo' => 'kit', 'alvo_id' => '1', 'chave_submissao' => $chave,
        ])->assertSessionHasErrors(['alvo_tipo', 'alvo_id']);

        $this->assertSame(0, SolicitacaoAtendimento::query()->count());

        // Rate limit homologado (config 2/min): terceira tentativa recebe 429.
        config(['recepcao.rate_limit_por_minuto' => 2]);
        RateLimiter::clear('recepcao:127.0.0.1');
        $this->flushSession();
        $this->enviar()->assertOk();
        $this->enviar(['relato' => 'Relato 2'])->assertOk();
        $this->enviar(['relato' => 'Relato 3'])->assertStatus(429)->assertSee('Muitas tentativas');
    }

    public function test_admin_so_ve_metadados_sanitizados_e_kit_no_assunto_fica_cifrado(): void
    {
        $resposta = $this->enviar([
            'categoria' => 'duvida_geral',
            'assunto' => 'Meu telefone do Kit é 71 99999-0000, Rua Secreta 55',
            'relato' => 'Relato com endereço Kit Rua Secreta 55 e contato pessoal',
            'contato' => '71 98888-7777',
        ]);
        $protocolo = $this->protocoloDe($resposta);

        $this->actingAs($this->gestor)->get('/admin/atendimento/recepcao')->assertOk()
            ->assertSee($protocolo)->assertSee('duvida_geral')->assertSee('pendente')->assertSee('CG, SG')
            ->assertDontSee('Rua Secreta 55')->assertDontSee('99999-0000')->assertDontSee('98888-7777')
            ->assertDontSee('Relato com endereço');

        // Lista sanitizada do serviço não contém conteúdo/contato/assunto.
        $lista = json_encode($this->servico->pendentesSanitizadas(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Rua Secreta', $lista);
        $this->assertStringNotContainsString('99999-0000', $lista);
        $this->assertStringNotContainsString('98888-7777', $lista);
        $this->assertStringNotContainsString('Relato com endereço', $lista);

        // O original continua recuperável apenas pelo modelo cifrado (leitura autorizada futura), não em claro no banco.
        $s = SolicitacaoAtendimento::query()->firstOrFail();
        $this->assertStringContainsString('Rua Secreta 55', (string) $s->assunto_cifrado);
        $this->assertStringContainsString('Rua Secreta 55', (string) $s->relato_cifrado);
        $this->assertStringNotContainsString('Rua Secreta 55', (string) DB::table('solicitacoes_atendimento')->value('assunto_cifrado'));
    }

    public function test_falha_de_trilha_reverte_solicitacao_e_outbox(): void
    {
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
            app(ReceberSolicitacao::class)->receber(
                ['categoria' => 'outro', 'relato' => 'Sem confirmação'],
                (string) Str::uuid(), (string) Str::uuid(),
            );
            $this->fail('Falha de trilha deveria reverter tudo.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, SolicitacaoAtendimento::query()->count());
        $this->assertSame(0, EventoOutbox::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        // Depois da falha, nova tentativa com nova chave confirma normalmente.
        $r = app(ReceberSolicitacao::class)->receber(['categoria' => 'outro', 'relato' => 'Com trilha'], (string) Str::uuid(), (string) Str::uuid());
        $this->assertStringStartsWith('QNA-', $r['protocolo']);
        $this->assertSame(1, EventoOutbox::query()->count());
    }
}
