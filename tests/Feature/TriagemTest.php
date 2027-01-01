<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ManterConfiguracao;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TriagemTest extends TestCase
{
    private Usuario $gestor;

    private Usuario $gestor2;

    private Usuario $conferente;

    private Usuario $comum;

    private SolicitacaoAtendimento $pedido;

    protected function setUp(): void
    {
        parent::setUp();
        app(CatalogoEncargos::class)->garantir();
        config([
            'triagem.habilitada' => true,
            'triagem.resposta_habilitada' => true,
            'triagem.alvos_permitidos' => ['referencia_publica'],
            'triagem.conferentes' => ['conferente@example.invalid'],
            'recepcao.habilitavel' => true,
        ]);
        $this->gestor = $this->novoUsuario('Gestor Um', 'gestor-triagem@example.invalid', 'CG');
        $this->gestor2 = $this->novoUsuario('Gestor Dois', 'gestor2-triagem@example.invalid', 'SG');
        $this->conferente = $this->novoUsuario('Conferente E2K', 'conferente@example.invalid');
        $this->comum = $this->novoUsuario('Pessoa Comum', 'comum-triagem@example.invalid');

        $recepcao = app(ReceberSolicitacao::class);
        $recepcao->definirHabilitacao(true, 0, 'Sintético teste', $this->gestor);
        $r = $recepcao->receber([
            'categoria' => 'duvida_geral',
            'assunto' => 'Assunto original XYZ',
            'relato' => 'Relato sensível com Rua Kit 123 e telefone 71 99999-0000 e contato lia@example.invalid.',
            'contato' => 'lia@example.invalid',
        ], (string) Str::uuid(), (string) Str::uuid());
        $this->pedido = SolicitacaoAtendimento::query()->where('protocolo', $r['protocolo'])->firstOrFail();
    }

    private function novoUsuario(string $nome, string $email, ?string $codigoEncargo = null): Usuario
    {
        $p = new Pessoa;
        $p->nome_exibicao = $nome;
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();
        $u = Usuario::query()->create(['pessoa_id' => $p->id, 'email' => $email, 'password' => 'x-segura', 'ativo' => true]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();
        if ($codigoEncargo !== null) {
            $e = Encargo::query()->where('codigo', $codigoEncargo)->firstOrFail();
            $d = DesignacaoServico::query()->create([
                'pessoa_id' => $p->id, 'encargo_id' => $e->id,
                'inicio' => '2026-12-01T03:00:00+00:00', 'termino' => '2027-03-01T03:00:00+00:00', 'status' => 'ativo',
            ]);
            $d->forceFill(['revisao' => 1])->save();
        }

        return $u->refresh();
    }

    private function conferirELiberar(bool $liberarContato = false): void
    {
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$this->pedido->id.'/conferir', [
            'conferencia_ref' => 'CONF-E2K-1', 'projecao_sanitizada' => 'Dúvida geral sobre horários das reuniões.', 'versao' => $v,
        ])->assertRedirect(route('admin.pedidos.show', $this->pedido));
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$this->pedido->id.'/liberar', [
            'liberar_contato' => $liberarContato ? '1' : null, 'versao' => $v,
        ])->assertRedirect(route('admin.pedidos.show', $this->pedido));
        $this->pedido->refresh();
    }

    public function test_acesso_negado_e_triagem_desabilitada_por_padrao(): void
    {
        $this->get('/admin/pedidos')->assertRedirect(route('entrar.form'));
        $this->actingAs($this->comum)->get('/admin/pedidos')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'atendimento.acesso.negado', 'usuario_id' => $this->comum->id]);

        config(['triagem.habilitada' => false]);
        $this->actingAs($this->gestor)->get('/admin/pedidos')->assertOk()->assertSee('desabilitada')->assertDontSee($this->pedido->protocolo);
        $this->actingAs($this->gestor)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()->assertSee('desabilitada')->assertDontSee('Relato sensível');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor->id, 'motivo' => 'Teste', 'versao' => 1,
        ])->assertSessionHasErrors('atendimento');
        $this->assertSame(1, $this->pedido->fresh()->versao);
    }

    public function test_conferencia_invalida_nao_guarda_projecao_na_sessao(): void
    {
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$this->pedido->id.'/conferir', [
            'conferencia_ref' => '', 'projecao_sanitizada' => 'Conteúdo sensível em conferência', 'versao' => 1,
        ])->assertSessionHasErrors('conferencia_ref');

        $this->assertArrayNotHasKey('projecao_sanitizada', session()->get('_old_input', []));
    }

    public function test_caixa_metadados_original_so_conferente_projecao_liberada_e_contato_so_operador(): void
    {
        $this->actingAs($this->gestor)->get('/admin/pedidos')->assertOk()
            ->assertSee($this->pedido->protocolo)->assertSee('duvida_geral')
            ->assertSee('conteúdo aguardando conferência')
            ->assertDontSee('Assunto original XYZ')->assertDontSee('Rua Kit 123')->assertDontSee('lia@example.invalid');

        // CG/SG nunca vê o original.
        $this->actingAs($this->gestor)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()
            ->assertSee($this->pedido->protocolo)->assertSee('aguardando conferência')
            ->assertDontSee('Assunto original XYZ')->assertDontSee('Rua Kit 123')->assertDontSee('lia@example.invalid')
            ->assertDontSee('Original (restrito');

        // Conferente legitimado examina original com leitura auditada.
        $this->actingAs($this->conferente)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()
            ->assertSee('Original (restrito ao conferente legitimado)')
            ->assertSee('Assunto original XYZ')->assertSee('Rua Kit 123')->assertSee('lia@example.invalid');
        $this->assertDatabaseHas('auditorias', ['acao' => 'atendimento.original_lido', 'usuario_id' => $this->conferente->id]);

        // Conferência registrada não libera ainda para CG/SG.
        $this->conferirELiberar(false);
        $this->assertNotNull($this->pedido->conferencia_ref);
        $this->assertNotNull($this->pedido->projecao_liberada_em);
        $this->actingAs($this->gestor)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()
            ->assertSee('Dúvida geral sobre horários das reuniões.')
            ->assertDontSee('Rua Kit 123')
            ->assertDontSee('Assunto original XYZ');
        $this->assertDatabaseHas('auditorias', ['acao' => 'atendimento.projecao_lida', 'usuario_id' => $this->gestor->id]);
        $this->actingAs($this->gestor)->get('/admin/pedidos?q='.urlencode('horários'))->assertOk()->assertSee($this->pedido->protocolo);

        // Contato liberado: somente o responsável atribuído (operador do pedido) vê; outro CG/SG não.
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$this->pedido->id.'/liberar', [
            'liberar_contato' => '1', 'versao' => $v,
        ])->assertRedirect();
        $this->actingAs($this->gestor)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()->assertDontSee('lia@example.invalid');
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor->id, 'motivo' => 'Distribuição de triagem', 'versao' => $v,
        ])->assertRedirect(route('admin.pedidos.show', $this->pedido));
        $this->assertSame('em_analise', $this->pedido->fresh()->estado);
        $this->actingAs($this->gestor)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()
            ->assertSee('Contato de retorno liberado ao operador')->assertSee('lia@example.invalid');
        $this->assertDatabaseHas('auditorias', ['acao' => 'atendimento.contato_lido', 'usuario_id' => $this->gestor->id]);
        $this->actingAs($this->gestor2)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()
            ->assertSee('Dúvida geral sobre horários')
            ->assertDontSee('lia@example.invalid')->assertDontSee('Assunto original XYZ');
    }

    public function test_alvo_allowlist_efeito_encaminhamento_decisao_e_resposta_manual(): void
    {
        $this->conferirELiberar(true);
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor->id, 'motivo' => 'Responsável', 'versao' => $v,
        ])->assertRedirect();

        // Alvo: allowlist + par; inválido/desconhecido nega com mensagem genérica sem revelar existência.
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/vincular', [
            'alvo_tipo' => 'kit', 'alvo_id' => '1', 'motivo' => 'Kit', 'versao' => $v,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/vincular', [
            'alvo_tipo' => 'referencia_publica', 'alvo_id' => '999999', 'motivo' => 'Inexistente', 'versao' => $v,
        ])->assertSessionHasErrors('atendimento');
        $this->assertStringContainsString('Alvo indisponível ou não autorizado', (string) session('errors')->first('atendimento'));

        $ref = app(ManterConfiguracao::class)->salvarReferencia('Referência pública', 'https://na.org.br/virtual', 'publica', $this->gestor);
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/vincular', [
            'alvo_tipo' => 'referencia_publica', 'alvo_id' => (string) $ref->id, 'motivo' => 'Vincular referência', 'versao' => $v,
        ])->assertRedirect();
        $this->assertSame('https://na.org.br/virtual', $ref->fresh()->url);
        $this->assertSame('referencia_publica', $this->pedido->fresh()->alvo_tipo);

        // A decisão procedente deve preceder qualquer efeito sobre a fonte.
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/executar', ['versao' => $v, 'alvo_revisao' => 1])->assertSessionHasErrors('atendimento');
        $this->assertTrue($ref->fresh()->ativa);
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede', 'resposta_situacao' => 'pendente', 'versao' => $v,
        ])->assertSessionHasNoErrors();
        $v = (int) $this->pedido->fresh()->versao;
        // Revisão esperada da fonte: obsoleta é recusada sem alterar.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/executar', ['versao' => $v, 'alvo_revisao' => 99, 'motivo' => 'Revisão obsoleta'])->assertSessionHasErrors('atendimento');
        $this->assertTrue($ref->fresh()->ativa);
        // Executar efeito real pelo dono e impedir repetição.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/executar', ['versao' => $v, 'alvo_revisao' => 1, 'motivo' => 'Ocultar link'])->assertRedirect();
        $this->assertFalse($ref->fresh()->ativa);
        $this->assertSame(2, $ref->fresh()->revisao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'atendimento.executar', 'entidade_id' => (string) $this->pedido->id]);
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/executar', ['versao' => $v, 'alvo_revisao' => 1])->assertSessionHasErrors('atendimento');

        // Encaminhamento pendente posterior prevalece mesmo com efeito antigo concluído.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/encaminhar', [
            'encaminhamento_ref' => 'ENC-P2', 'encaminhamento_resultado' => 'pendente', 'motivo' => 'Aguardando confirmação', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede', 'resposta_situacao' => 'pendente', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('em_analise', $this->pedido->fresh()->estado);
        $this->assertSame('Encaminhamento pendente de confirmação', $this->pedido->fresh()->pendencia);
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/encaminhar', [
            'encaminhamento_ref' => 'ENC-C2', 'encaminhamento_resultado' => 'concluido', 'motivo' => 'Encaminhamento confirmado', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();

        // Decisão procedente sem resposta e com contato permanece em análise com pendência.
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede', 'resposta_situacao' => 'inviavel', 'versao' => $v,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede', 'resposta_situacao' => 'pendente', 'versao' => $v,
        ])->assertRedirect();
        $this->assertSame('em_analise', $this->pedido->fresh()->estado);
        $this->assertSame('Resposta pendente', $this->pedido->fresh()->pendencia);
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede', 'resposta_situacao' => 'registrada', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertSessionHasErrors('atendimento');

        // Resposta manual: outro gestor (não responsável) não registra; responsável registra sem envio automático.
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor2)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Resposta manual XYZ', 'destino_canal' => 'telefone institucional', 'resultado' => 'tentativa', 'versao' => $v,
        ])->assertForbidden();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Resposta manual XYZ', 'destino_canal' => 'telefone institucional', 'resultado' => 'tentativa', 'versao' => $v,
        ])->assertRedirect();
        $resp = TratamentoAtendimento::query()->where('acao', 'responder')->firstOrFail();
        $this->assertSame('Resposta manual XYZ', $resp->resposta_cifrada);
        $this->assertStringNotContainsString('Resposta manual XYZ', (string) DB::table('tratamentos_atendimento')->where('id', $resp->id)->value('resposta_cifrada'));
        $this->assertStringNotContainsString('Resposta manual XYZ', json_encode($resp->toArray()));
        $audit = Auditoria::query()->where('acao', 'atendimento.responder')->firstOrFail();
        $this->assertStringNotContainsString('Resposta manual XYZ', json_encode($audit->depois_redigido));
        $this->assertSame('Resposta aguardando confirmação', $this->pedido->fresh()->pendencia);

        // Resultado desconhecido: reconciliação antes de nova tentativa.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Resposta manual XYZ', 'destino_canal' => 'telefone institucional', 'resultado' => 'desconhecido', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('Resultado da resposta desconhecido — reconciliar', $this->pedido->fresh()->pendencia);
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede', 'resposta_situacao' => 'registrada', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Resposta manual XYZ', 'destino_canal' => 'telefone institucional', 'resultado' => 'preparada', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Nova tentativa', 'destino_canal' => 'telefone institucional', 'resultado' => 'tentativa', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Resposta manual XYZ', 'destino_canal' => 'telefone institucional', 'resultado' => 'entregue', 'motivo' => 'Evidência conferida', 'evidencia_ref' => 'COMPROVANTE-ATEND-001', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->assertNull($this->pedido->fresh()->pendencia);

        // Decisão final atendida com efeito executado + resposta registrada.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Encaminhado e respondido', 'resposta_situacao' => 'registrada', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('atendida', $this->pedido->fresh()->estado);
        $this->assertNull($this->pedido->fresh()->pendencia);
    }

    public function test_sem_contato_indeferimento_pendencia_de_efeito_e_encaminhamento(): void
    {
        $recepcao = app(ReceberSolicitacao::class);
        $r = $recepcao->receber(['categoria' => 'outro', 'relato' => 'Pedido sem contato'], (string) Str::uuid(), (string) Str::uuid());
        $s = SolicitacaoAtendimento::query()->where('protocolo', $r['protocolo'])->firstOrFail();

        // Sem contato: pendente não finaliza; inviável finaliza improcedente; procedente sem efeito fica pendente.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s->id.'/decidir', [
            'decisao' => 'improcedente', 'motivo' => 'Sem cabimento', 'resposta_situacao' => 'pendente', 'versao' => 1,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s->id.'/decidir', [
            'decisao' => 'improcedente', 'motivo' => 'Sem cabimento', 'resposta_situacao' => 'inviavel', 'versao' => 1,
        ])->assertRedirect();
        $this->assertSame('indeferida', $s->fresh()->estado);
        $this->assertNull($s->fresh()->pendencia);

        // Encaminhamento exige projeção liberada; depois permite decisão final com retorno inviável (sem contato).
        $r2 = $recepcao->receber(['categoria' => 'outro', 'relato' => 'Pedido para encaminhar'], (string) Str::uuid(), (string) Str::uuid());
        $s2 = SolicitacaoAtendimento::query()->where('protocolo', $r2['protocolo'])->firstOrFail();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/encaminhar', [
            'encaminhamento_ref' => 'ENC-1', 'encaminhamento_resultado' => 'concluido', 'motivo' => 'Antes de liberar', 'versao' => 1,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$s2->id.'/conferir', [
            'conferencia_ref' => 'CONF-2', 'projecao_sanitizada' => 'Pedido sanitizado sem contato.', 'versao' => 1,
        ])->assertRedirect();
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$s2->id.'/liberar', ['versao' => 2])->assertRedirect();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede sem efeito', 'resposta_situacao' => 'inviavel', 'versao' => 3,
        ])->assertRedirect();
        $this->assertSame('em_analise', $s2->fresh()->estado);
        $this->assertSame('Efeito/encaminhamento pendente', $s2->fresh()->pendencia);
        // Intenção pendente não conta como conclusão do encaminhamento.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/encaminhar', [
            'encaminhamento_ref' => 'ENC-P', 'encaminhamento_resultado' => 'pendente', 'motivo' => 'Aguardando confirmação', 'versao' => (int) $s2->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('Encaminhamento pendente de confirmação', $s2->fresh()->pendencia);
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Ainda sem confirmação', 'resposta_situacao' => 'inviavel', 'versao' => (int) $s2->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('em_analise', $s2->fresh()->estado);
        $this->assertSame('Encaminhamento pendente de confirmação', $s2->fresh()->pendencia);
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/encaminhar', [
            'encaminhamento_ref' => 'ENC-2', 'encaminhamento_resultado' => 'concluido', 'motivo' => 'Encaminhado e confirmado', 'versao' => (int) $s2->fresh()->versao,
        ])->assertRedirect();
        // Um encaminhamento pendente posterior prevalece sobre conclusão antiga.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/encaminhar', [
            'encaminhamento_ref' => 'ENC-3', 'encaminhamento_resultado' => 'pendente', 'motivo' => 'Novo encaminhamento pendente', 'versao' => (int) $s2->fresh()->versao,
        ])->assertRedirect();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Pendente mais recente', 'resposta_situacao' => 'inviavel', 'versao' => (int) $s2->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('em_analise', $s2->fresh()->estado);
        $this->assertSame('Encaminhamento pendente de confirmação', $s2->fresh()->pendencia);
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/encaminhar', [
            'encaminhamento_ref' => 'ENC-4', 'encaminhamento_resultado' => 'concluido', 'motivo' => 'Confirmado novamente', 'versao' => (int) $s2->fresh()->versao,
        ])->assertRedirect();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$s2->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Encaminhado', 'resposta_situacao' => 'inviavel', 'versao' => (int) $s2->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('atendida', $s2->fresh()->estado);
    }

    public function test_leitura_original_auditada_dentro_da_transacao_de_autorizacao(): void
    {
        $nivelInicial = DB::transactionLevel();
        $original = app(RegistrarAuditoria::class);
        $this->app->bind(RegistrarAuditoria::class, fn () => new class($nivelInicial) extends RegistrarAuditoria
        {
            public function __construct(private readonly int $nivelInicial) {}

            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'atendimento.original_lido' && DB::transactionLevel() <= $this->nivelInicial) {
                    throw new \RuntimeException('Auditoria fora da transação da leitura.');
                }

                return parent::registrar($dados);
            }
        });
        $this->limparControllerDaRota('admin.pedidos.show');
        $this->actingAs($this->conferente)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()->assertSee('Rua Kit 123');
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $this->limparControllerDaRota('admin.pedidos.show');
    }

    public function test_negativas_conferente_revogado_versao_obsoleta_falha_de_trilha_e_fail_closed(): void
    {
        // Conferente revogado perde acesso e não confere.
        config(['triagem.conferentes' => []]);
        $this->actingAs($this->conferente)->get('/admin/pedidos/'.$this->pedido->id)->assertForbidden();
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$this->pedido->id.'/conferir', [
            'conferencia_ref' => 'X', 'projecao_sanitizada' => 'Texto', 'versao' => 1,
        ])->assertForbidden();
        config(['triagem.conferentes' => ['conferente@example.invalid']]);

        // Versão obsoleta recusa sem sobrescrever.
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor->id, 'motivo' => 'Primeira', 'versao' => $v,
        ])->assertRedirect();
        $this->actingAs($this->gestor2)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor2->id, 'motivo' => 'Segunda obsoleta', 'versao' => $v,
        ])->assertSessionHasErrors('atendimento');
        $this->assertSame($this->gestor->id, $this->pedido->fresh()->responsavel_id);

        // Fail-closed de leitura sensível: falha de trilha no original/projeção nega antes de exibir.
        $this->conferirELiberar(false);
        $original = app(RegistrarAuditoria::class);
        foreach (['atendimento.original_lido' => $this->conferente, 'atendimento.projecao_lida' => $this->gestor] as $acaoFalha => $usuario) {
            $this->app->bind(RegistrarAuditoria::class, fn () => new class($acaoFalha) extends RegistrarAuditoria
            {
                public function __construct(private readonly string $falha) {}

                public function registrar(array $dados): Auditoria
                {
                    if (($dados['acao'] ?? null) === $this->falha) {
                        throw new \RuntimeException('falha simulada de trilha');
                    }

                    return parent::registrar($dados);
                }
            });
            // Reinstancia controller com novo binding via app resolve em cada request.
            $this->limparControllerDaRota('admin.pedidos.show');
            $resposta = $this->actingAs($usuario)->get('/admin/pedidos/'.$this->pedido->id);
            $resposta->assertStatus(503);
            $this->assertStringNotContainsString('Rua Kit 123', (string) $resposta->getContent());
            $this->assertStringNotContainsString('Dúvida geral sobre horários', (string) $resposta->getContent());
        }
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);
        $this->limparControllerDaRota('admin.pedidos.show');

        // Falha de trilha em mutação reverte atribuição/tratamento.
        $versaoAntes = (int) $this->pedido->fresh()->versao;
        $qtdAntes = TratamentoAtendimento::query()->count();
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
            app(TratarSolicitacao::class)->atribuir(
                $this->pedido->id, $this->gestor2->id, 'Com falha de trilha', $versaoAntes, $this->gestor,
            );
            $this->fail('Falha de trilha deveria reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($versaoAntes, (int) $this->pedido->fresh()->versao);
        $this->assertSame($qtdAntes, TratamentoAtendimento::query()->count());
        $this->app->bind(RegistrarAuditoria::class, fn () => $original);

        // Perda de autoridade: gestor perde designação; outra CG/SG reatribui (atribuição antiga não é permissão).
        $this->actingAs($this->gestor)->get('/admin/pedidos')->assertOk();
        DesignacaoServico::query()->where('pessoa_id', $this->gestor->pessoa_id)->update(['status' => 'entregue']);
        $this->actingAs($this->gestor)->get('/admin/pedidos')->assertForbidden();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'improcedente', 'motivo' => 'Tentativa', 'resposta_situacao' => 'pendente', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertForbidden();
        $this->actingAs($this->gestor2)->get('/admin/pedidos/'.$this->pedido->id)->assertOk()->assertSee('sem autoridade vigente');
        $this->actingAs($this->gestor2)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor2->id, 'motivo' => 'Reatribuição após vacância', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame($this->gestor2->id, $this->pedido->fresh()->responsavel_id);
    }

    public function test_pii_em_campos_livres_e_evidencia_comprovavel_sao_exigidas(): void
    {
        // Motivo com contato/endereço/documento é recusado sem persistir tratamento/trilha.
        foreach (['E-mail lia@example.invalid', 'Telefone 71 99999-0000', 'Endereço Rua Kit 123', 'CPF 123.456.789-00', 'R. das Flores, 12'] as $motivo) {
            $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
                'responsavel_id' => $this->gestor->id, 'motivo' => $motivo,
                'versao' => (int) $this->pedido->fresh()->versao,
            ])->assertSessionHasErrors('atendimento');
            $this->assertNull(session()->getOldInput('motivo'));
        }
        $this->assertSame(1, (int) $this->pedido->fresh()->versao);
        $this->assertSame(0, TratamentoAtendimento::query()->where('solicitacao_id', $this->pedido->id)->count());
        // Falha de validação em outro campo também não repopula o motivo com PII.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor->id, 'motivo' => 'R. das Flores, 12',
        ])->assertSessionHasErrors(['versao']);
        $this->assertNull(session()->getOldInput('motivo'));

        // PII em projeção/referência de conferência e de encaminhamento é recusada.
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$this->pedido->id.'/conferir', [
            'conferencia_ref' => 'CONF-1', 'projecao_sanitizada' => 'Contato do solicitante: lia@example.invalid, Rua Kit 123', 'versao' => 1,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->conferente)->post('/admin/pedidos/'.$this->pedido->id.'/conferir', [
            'conferencia_ref' => 'Rua Kit 123', 'projecao_sanitizada' => 'Dúvida geral sobre reuniões.', 'versao' => 1,
        ])->assertSessionHasErrors('atendimento');
        $this->assertNull(session()->getOldInput('conferencia_ref'));
        $this->assertNull(session()->getOldInput('projecao_sanitizada'));
        $this->conferirELiberar(true);
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/encaminhar', [
            'encaminhamento_ref' => 'lia@example.invalid', 'encaminhamento_resultado' => 'concluido', 'motivo' => 'Encaminhar', 'versao' => $v,
        ])->assertSessionHasErrors('atendimento');

        // Prepara resposta: atribui, decide procedente e registra tentativa/desconhecido.
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/atribuir', [
            'responsavel_id' => $this->gestor->id, 'motivo' => 'Responsável pela resposta', 'versao' => $v,
        ])->assertRedirect();
        $v = (int) $this->pedido->fresh()->versao;
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/decidir', [
            'decisao' => 'procedente', 'motivo' => 'Procede', 'resposta_situacao' => 'pendente', 'versao' => $v,
        ])->assertRedirect();
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Retorno manual', 'destino_canal' => 'telefone institucional', 'resultado' => 'desconhecido',
            'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->assertSame('Resultado da resposta desconhecido — reconciliar', $this->pedido->fresh()->pendencia);

        // Entregue/reconciliação sem referência de evidência comprovável é recusado; com evidência conclui.
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Retorno manual', 'destino_canal' => 'telefone institucional', 'resultado' => 'entregue',
            'motivo' => 'Reconciliação declarada', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Retorno manual', 'destino_canal' => 'telefone institucional', 'resultado' => 'falha',
            'motivo' => 'Falha reconciliada', 'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertSessionHasErrors('atendimento');
        $this->actingAs($this->gestor)->post('/admin/pedidos/'.$this->pedido->id.'/responder', [
            'resposta' => 'Retorno manual', 'destino_canal' => 'telefone institucional', 'resultado' => 'entregue',
            'motivo' => 'Reconciliação declarada', 'evidencia_ref' => 'PROTOCOLO-ATEND-2026-0099',
            'versao' => (int) $this->pedido->fresh()->versao,
        ])->assertRedirect();
        $this->assertNull($this->pedido->fresh()->pendencia);
        $this->assertDatabaseHas('tratamentos_atendimento', ['solicitacao_id' => $this->pedido->id, 'resultado' => 'entregue', 'evidencia_ref' => 'PROTOCOLO-ATEND-2026-0099']);

        // Nada de PII ensaiada ficou gravado em tratamentos, histórico ou trilha de atendimento.
        $trat = TratamentoAtendimento::query()->where('solicitacao_id', $this->pedido->id)->get()->toJson();
        $audits = Auditoria::query()->where('modulo', 'atendimento')->get()->toJson();
        foreach (['lia@example.invalid', '71 99999-0000', 'Rua Kit 123', '123.456.789-00'] as $pii) {
            $this->assertStringNotContainsString($pii, $trat);
            $this->assertStringNotContainsString($pii, $audits);
        }
    }

    private function limparControllerDaRota(string $nome): void
    {
        $rota = app('router')->getRoutes()->getByName($nome);
        if ($rota === null) {
            return;
        }
        $ref = new \ReflectionObject($rota);
        while ($ref !== false && ! $ref->hasProperty('controller')) {
            $ref = $ref->getParentClass();
        }
        if ($ref !== false) {
            $prop = $ref->getProperty('controller');
            $prop->setAccessible(true);
            $prop->setValue($rota, null);
        }
    }
}
