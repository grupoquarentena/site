<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\ConsumirProtocolo;
use App\Funcionalidades\Comunicacao\EnviarEmail;
use App\Funcionalidades\Comunicacao\EnviarMensagem;
use App\Funcionalidades\Comunicacao\ReceberSolicitacao;
use App\Funcionalidades\Comunicacao\VersionarModelo;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ResolverEnderecos;
use App\Mail\AvisoProtocoloMail;
use App\Models\Auditoria;
use App\Models\CredencialIntegracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\EventoOutbox;
use App\Models\Integracao;
use App\Models\MensagemSaida;
use App\Models\ModeloMensagem;
use App\Models\Pessoa;
use App\Models\SolicitacaoAtendimento;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AvisoProtocoloTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        config([
            'comunicacao.avisos_protocolo.habilitado' => true,
            'comunicacao.integracoes.hosts_permitidos' => ['integracoes.example.com'],
            'comunicacao.mensagens.rate_limit_por_minuto' => 100,
            'comunicacao.mensagens.circuit_breaker_falhas' => 100,
        ]);
        $this->app->instance(ResolverEnderecos::class, new class extends ResolverEnderecos
        {
            /** @return list<string> */
            public function resolver(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    private function pessoa(string $nome): Pessoa
    {
        $p = new Pessoa;
        $p->nome_exibicao = $nome;
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();

        return $p;
    }

    private function conta(Pessoa $p, ?string $email = null): Usuario
    {
        $u = Usuario::query()->create(['pessoa_id' => $p->id, 'email' => $email ?? 'u-'.Str::random(6).'@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $u;
    }

    private function designar(Pessoa $p, string $codigo, string $nome): Usuario
    {
        $e = Encargo::query()->firstOrCreate(['codigo' => $codigo], ['nome' => $nome, 'tipo' => 'mesa', 'ativo' => true]);
        DesignacaoServico::query()->create(['pessoa_id' => $p->id, 'encargo_id' => $e->id, 'inicio' => now()->subDay(), 'termino' => now()->addDays(90), 'status' => 'ativo']);

        return $this->conta($p);
    }

    private function criarModeloAviso(): void
    {
        $cg = $this->designar($this->pessoa('Modelo CG'), 'CG', 'Coordenador Geral');
        $s = app(VersionarModelo::class);
        $s->salvar('aviso_protocolo_v1', 'Aviso de protocolo', 'mensagem', 'Novo protocolo {{ protocolo }} — {{ categoria }}. Consulte a caixa restrita: {{ link_portal }}', 0, $cg);
        $m = ModeloMensagem::query()->where('chave', 'aviso_protocolo_v1')->firstOrFail();
        $p = $s->registrarPrevia($m->id, 1, $cg);
        $s->aprovar($m->id, 1, 1, $cg, (int) $p->getKey());
    }

    /** @param list<array{papel:string,chave:string}> $intencoes */
    private function evento(string $protocolo, array $intencoes, string $categoria = 'acolhimento'): EventoOutbox
    {
        $s = new SolicitacaoAtendimento;
        $s->protocolo = $protocolo;
        $s->categoria = $categoria;
        $s->setAttribute('assunto_cifrado', 'Relato íntimo sigiloso NÃO_EXPOR');
        $s->setAttribute('relato_cifrado', 'Conteúdo privado detalhado NÃO_EXPOR');
        $s->setAttribute('contato_cifrado', '5571999998888 NÃO_EXPOR');
        $s->estado = 'recebida';
        $s->versao = 1;
        $s->chave_ref = 'ref-'.Str::random(8);
        $s->contexto_protegido = Str::random(24);
        $s->submissao_protegida = Str::random(24);
        $s->identidade_operacao_protegida = Str::uuid()->toString();
        $s->correlacao = (string) Str::uuid();
        $s->recebida_em = CarbonImmutable::now()->utc();
        $s->save();
        $e = new EventoOutbox;
        $e->tipo = ReceberSolicitacao::TIPO_EVENTO;
        $e->versao_contrato = '1.0';
        $e->chave_evento = hash('sha256', 'evento:'.$protocolo);
        $e->solicitacao_id = $s->getKey();
        $e->ocorrido_em = CarbonImmutable::now()->utc();
        $e->correlacao = $s->correlacao;
        $e->categoria = $categoria;
        $e->finalidade = 'aviso_privado_recepcao';
        $e->setAttribute('intencoes', $intencoes);
        $e->estado = 'pendente';
        $e->save();

        return $e;
    }

    /** @return list<array{papel:string,chave:string}> */
    private function intencoes(string $protocolo): array
    {
        return [
            ['papel' => 'CG', 'chave' => hash('sha256', 'recepcao:evento:'.$protocolo.':CG'), 'finalidade' => 'aviso_privado_recepcao', 'destino' => 'aviso_privado_cg'],
            ['papel' => 'SG', 'chave' => hash('sha256', 'recepcao:evento:'.$protocolo.':SG'), 'finalidade' => 'aviso_privado_recepcao', 'destino' => 'aviso_privado_sg'],
        ];
    }

    private function prepararGrupoEModelo(): void
    {
        $this->criarModeloAviso();
        app(EnviarMensagem::class)->autorizarGrupo('Mesa', '120363000000000050@g.us', 'mesa', $this->designar($this->pessoa('Mesa CG'), 'CG', 'Coordenador Geral'));
    }

    private function prepararEnvio(): void
    {
        $gestor = $this->designar($this->pessoa('Gestor Envio'), 'CG', 'Coordenador Geral');
        $i = Integracao::query()->create(['chave' => 'evolution', 'nome' => 'Evolution', 'endpoint' => 'https://integracoes.example.com/api', 'versao_api' => 'v2', 'ativo' => true, 'editavel_por' => 'CG,SG', 'escopo' => 'comunicacao', 'revisao' => 2]);
        CredencialIntegracao::query()->create(['integracao_id' => $i->id, 'provedor' => 'evolution', 'segredo_ref' => 'db', 'segredo_cifrado' => 'segredo-super-secreto-123', 'rotacionado_em' => now()->utc(), 'versao' => 1, 'confirmada_em' => now()->utc(), 'endpoint_confirmado' => 'https://integracoes.example.com/api']);
        app(EnviarMensagem::class)->definirHabilitada(true, $gestor);
    }

    /** @return array<string, mixed> */
    private function estadoObrigacao(int $eventoId, string $papel): array
    {
        $e = EventoOutbox::query()->find($eventoId);
        foreach ((array) ($e?->getAttribute('intencoes') ?? []) as $i) {
            if (is_array($i) && ($i['papel'] ?? null) === $papel && is_array($i['protocolo_estado'] ?? null)) {
                return $i['protocolo_estado'];
            }
        }

        return [];
    }

    private function mailsPara(string $email): int
    {
        return Mail::sent(AvisoProtocoloMail::class)->filter(fn (AvisoProtocoloMail $m): bool => $m->hasTo($email))->count();
    }

    public function test_duas_obrigacoes_cg_sg_email_sanitizado_grupo_unico_replay_e_troca_titular(): void
    {
        $this->prepararGrupoEModelo();
        $cg = $this->designar($this->pessoa('Chefe CG'), 'CG', 'Coordenador Geral');
        $sg = $this->designar($this->pessoa('Chefe SG'), 'SG', 'Secretário Geral');
        $evento = $this->evento('PROT-2027-0001', $this->intencoes('PROT-2027-0001'));
        $r = app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame(1, $r['eventos']);
        $this->assertSame(2, $r['obrigacoes_atendidas']);
        $this->assertSame(1, $r['mensagens_grupo_criadas']);
        $this->assertSame(1, $this->mailsPara($cg->email));
        $this->assertSame(1, $this->mailsPara($sg->email));
        Mail::assertSent(AvisoProtocoloMail::class, function (AvisoProtocoloMail $mail) use ($cg): bool {
            $texto = $mail->render();

            return $mail->hasTo($cg->email) && $mail->protocolo === 'PROT-2027-0001' && str_contains($texto, 'PROT-2027-0001') && ! str_contains($texto, 'NÃO_EXPOR') && ! str_contains($texto, '5571999998888');
        });
        $this->assertSame('atendida', $this->estadoObrigacao((int) $evento->id, 'CG')['estado']);
        $this->assertSame('atendida', $this->estadoObrigacao((int) $evento->id, 'SG')['estado']);
        $msg = MensagemSaida::query()->where('origem', 'evento')->where('chave_idempotencia', 'like', 'protocolo:%')->firstOrFail();
        $this->assertSame('protocolo:'.$evento->id.':grupo:'.$msg->grupo_id, $msg->chave_idempotencia);
        $this->assertSame(['evento_id', 'protocolo', 'categoria'], array_keys($msg->getAttribute('contexto_cifrado')));
        $audit = (string) json_encode(Auditoria::query()->where('acao', 'like', 'protocolo.%')->get()->toArray());
        $this->assertStringNotContainsString('NÃO_EXPOR', $audit);
        $this->assertStringNotContainsString('5571999998888', $audit);

        // Replay e novo titular não reabrem obrigação já atendida nem duplicam grupo.
        $this->designar($this->pessoa('Novo SG'), 'SG', 'Secretário Geral');
        $r2 = app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame(0, $r2['obrigacoes_atendidas']);
        $this->assertSame(0, $r2['mensagens_grupo_criadas']);
        $this->assertSame(1, $this->mailsPara($cg->email));
        $this->assertSame(1, $this->mailsPara($sg->email));
        $this->assertSame(1, MensagemSaida::query()->where('origem', 'evento')->where('chave_idempotencia', 'like', 'protocolo:%')->count());
    }

    public function test_vacancia_transporte_incerto_e_replay_nao_reabre(): void
    {
        $this->prepararGrupoEModelo();
        $cg = $this->designar($this->pessoa('Chefe CG 2'), 'CG', 'Coordenador Geral');
        $sg = $this->designar($this->pessoa('Chefe SG 2'), 'SG', 'Secretário Geral');
        $evento = $this->evento('PROT-2027-0002', $this->intencoes('PROT-2027-0002'));
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame(1, $this->mailsPara($cg->email));
        $this->assertSame(1, $this->mailsPara($sg->email));
        foreach (['CG', 'SG'] as $papel) {
            $this->assertSame('atendida', $this->estadoObrigacao((int) $evento->id, (string) $papel)['estado']);
        }

        // Vacância de CG em evento novo: CG pendente, SG atendido; grupo sanitizado criado.
        DesignacaoServico::query()->whereHas('encargo', fn ($q) => $q->where('codigo', 'CG'))->update(['status' => 'concluido', 'termino' => now()->subMinute()]);
        $evento2 = $this->evento('PROT-2027-0003', $this->intencoes('PROT-2027-0003'));
        app(ConsumirProtocolo::class)->executar('teste');
        $obCg = $this->estadoObrigacao((int) $evento2->id, 'CG');
        $obSg = $this->estadoObrigacao((int) $evento2->id, 'SG');
        $this->assertSame('pendente', $obCg['estado']);
        $this->assertSame('sem_titular_elegivel', $obCg['motivo']);
        $this->assertSame('atendida', $obSg['estado']);
        $this->assertSame(2, MensagemSaida::query()->where('origem', 'evento')->where('chave_idempotencia', 'like', 'protocolo:%')->count());
        $this->assertSame(2, $this->mailsPara($sg->email));
        $this->assertSame(1, $this->mailsPara($cg->email));

        // Resultado incerto não permite retry cego.
        $this->app->instance(EnviarEmail::class, new class extends EnviarEmail
        {
            public function enviar(string $destinatario, Mailable $mensagem): void
            {
                throw new \RuntimeException('timeout SMTP incerto');
            }
        });
        $evento3 = $this->evento('PROT-2027-0004', $this->intencoes('PROT-2027-0004'));
        app(ConsumirProtocolo::class)->executar('teste');
        $obInc = $this->estadoObrigacao((int) $evento3->id, 'SG');
        $this->assertSame('desconhecido', $obInc['estado']);
        $totalAntes = $this->mailsPara($sg->email);
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame($totalAntes, $this->mailsPara($sg->email));
        $this->assertSame('desconhecido', $this->estadoObrigacao((int) $evento3->id, 'SG')['estado']);
    }

    public function test_gate_desligado_mantem_pendencias_e_worker_renderiza_grupo_sem_privado(): void
    {
        $this->prepararEnvio();
        $this->prepararGrupoEModelo();
        $cg3 = $this->designar($this->pessoa('Chefe CG 3'), 'CG', 'Coordenador Geral');
        $sg3 = $this->designar($this->pessoa('Chefe SG 3'), 'SG', 'Secretário Geral');
        config(['comunicacao.avisos_protocolo.habilitado' => false]);
        $evento = $this->evento('PROT-2027-0005', $this->intencoes('PROT-2027-0005'));
        app(ConsumirProtocolo::class)->executar('teste');
        Mail::assertNothingSent();
        $ob = $this->estadoObrigacao((int) $evento->id, 'CG');
        $this->assertSame('gate_operacional_desligado', $ob['motivo']);
        $this->assertSame(0, MensagemSaida::query()->where('origem', 'evento')->where('chave_idempotencia', 'like', 'protocolo:%')->count());

        config(['comunicacao.avisos_protocolo.habilitado' => true]);
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame(1, $this->mailsPara($cg3->email));
        $this->assertSame(1, $this->mailsPara($sg3->email));
        $msg = MensagemSaida::query()->where('origem', 'evento')->where('chave_idempotencia', 'like', 'protocolo:%')->firstOrFail();
        Http::fake(['https://integracoes.example.com/api/message/sendText/quarentena' => Http::response(['key' => ['id' => 'ext-prot']], 200, ['Content-Type' => 'application/json'])]);
        app(EnviarMensagem::class)->processarMensagem($msg->id, 'teste');
        $this->assertSame('aceito_tecnico', $msg->fresh()->status, (string) $msg->fresh()->erro_redigido);
        Http::assertSent(fn ($request): bool => is_string($request['text']) && str_contains($request['text'], 'PROT-2027-0005') && str_contains($request['text'], 'acolhimento') && ! str_contains($request['text'], 'NÃO_EXPOR'));
    }

    public function test_policy_leitura_auditada_e_falha_de_trilha_503(): void
    {
        $this->prepararGrupoEModelo();
        $this->get('/admin/avisos-protocolo')->assertRedirect(route('entrar.form'));
        $comum = $this->conta($this->pessoa('Comum'));
        $this->actingAs($comum)->get('/admin/avisos-protocolo')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'aviso_protocolo.acesso.negado', 'usuario_id' => $comum->id]);
        $cg = $this->designar($this->pessoa('CG Leitura'), 'CG', 'Coordenador Geral');
        $this->actingAs($cg)->get('/admin/avisos-protocolo')->assertOk()->assertSee('Sem assunto, relato, contato');
        $this->assertDatabaseHas('auditorias', ['acao' => 'aviso_protocolo.consultado', 'usuario_id' => $cg->id]);
    }

    public function test_leitura_com_falha_de_trilha_nega_503(): void
    {
        $this->prepararGrupoEModelo();
        $cg = $this->designar($this->pessoa('CG Falha'), 'CG', 'Coordenador Geral');
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'aviso_protocolo.consultado') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        $this->actingAs($cg)->get('/admin/avisos-protocolo')->assertStatus(503);
    }

    public function test_aceite_anterior_nao_e_revertido_por_falha_posterior_e_gate_no_worker(): void
    {
        $cg = $this->designar($this->pessoa('CG rollback'), 'CG', 'Coordenador Geral');
        $sg = $this->designar($this->pessoa('SG rollback'), 'SG', 'Secretário Geral');
        // Remove CG extras para controlar dois envios: um aceite e um incerto.
        DesignacaoServico::query()->where('pessoa_id', '!=', $cg->pessoa_id)->whereHas('encargo', fn ($q) => $q->where('codigo', 'CG'))->update(['status' => 'concluido', 'termino' => now()->subMinute()]);
        $evento = $this->evento('PROT-2027-0006', $this->intencoes('PROT-2027-0006'));
        $chamadas = 0;
        $this->app->instance(EnviarEmail::class, new class($chamadas) extends EnviarEmail
        {
            public function __construct(public int &$chamadas) {}

            public function enviar(string $destinatario, Mailable $mensagem): void
            {
                $this->chamadas++;
                if ($this->chamadas === 2) {
                    throw new \RuntimeException('segundo envio incerto');
                }
                parent::enviar($destinatario, $mensagem);
            }
        });
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame('atendida', $this->estadoObrigacao((int) $evento->id, 'CG')['estado']);
        $this->assertSame('desconhecido', $this->estadoObrigacao((int) $evento->id, 'SG')['estado']);
        $this->assertSame(1, $this->mailsPara($cg->email));
        $this->assertSame(0, $this->mailsPara($sg->email));
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame(1, $this->mailsPara($cg->email));
        $this->assertSame(0, $this->mailsPara($sg->email));
        $this->assertSame('desconhecido', $this->estadoObrigacao((int) $evento->id, 'SG')['estado']);
    }

    public function test_evento_alem_dos_primeiros_200_e_processado_e_worker_respeita_gate(): void
    {
        $this->prepararEnvio();
        $this->prepararGrupoEModelo();
        $cg = $this->designar($this->pessoa('CG 201'), 'CG', 'Coordenador Geral');
        $sg = $this->designar($this->pessoa('SG 201'), 'SG', 'Secretário Geral');
        for ($i = 1; $i <= 200; $i++) {
            $int = [];
            foreach (['CG', 'SG'] as $papel) {
                $int[] = ['papel' => $papel, 'chave' => hash('sha256', 'recepcao:evento:PROT-DUMMY-'.$i.':'.$papel), 'finalidade' => 'aviso_privado_recepcao', 'destino' => 'aviso_privado_'.strtolower($papel), 'protocolo_estado' => ['estado' => 'atendida', 'motivo' => 'teste', 'protocolo' => 'PROT-DUMMY-'.$i, 'categoria' => 'acolhimento']];
            }
            $this->evento('PROT-DUMMY-'.$i, $int);
        }
        config(['comunicacao.avisos_protocolo.habilitado' => false]);
        $evento = $this->evento('PROT-2027-0201', $this->intencoes('PROT-2027-0201'));
        $this->assertGreaterThan(200, (int) $evento->id);
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame('gate_operacional_desligado', $this->estadoObrigacao((int) $evento->id, 'CG')['motivo']);
        $this->assertSame(0, MensagemSaida::query()->count());
    }

    public function test_worker_respeita_gate_desligado_apos_enfileirar_aviso_protocolo(): void
    {
        $this->prepararEnvio();
        $this->prepararGrupoEModelo();
        $this->designar($this->pessoa('CG gate worker'), 'CG', 'Coordenador Geral');
        $this->designar($this->pessoa('SG gate worker'), 'SG', 'Secretário Geral');
        $evento = $this->evento('PROT-2027-0202', $this->intencoes('PROT-2027-0202'));
        app(ConsumirProtocolo::class)->executar('teste');
        $msg = MensagemSaida::query()->where('chave_idempotencia', 'like', 'protocolo:'.$evento->id.':grupo:%')->firstOrFail();
        config(['comunicacao.avisos_protocolo.habilitado' => false]);
        app(EnviarMensagem::class)->processarMensagem($msg->id, 'teste');
        $this->assertSame('suspenso', $msg->fresh()->status);
    }

    public function test_revogacao_entre_reserva_e_envio_nao_envia_ao_ex_titular(): void
    {
        $cg = $this->designar($this->pessoa('CG revogacao'), 'CG', 'Coordenador Geral');
        $sg = $this->designar($this->pessoa('SG revogacao'), 'SG', 'Secretário Geral');
        DesignacaoServico::query()->where('pessoa_id', '!=', $cg->pessoa_id)->whereHas('encargo', fn ($q) => $q->where('codigo', 'CG'))->update(['status' => 'concluido', 'termino' => now()->subMinute()]);
        $evento = $this->evento('PROT-2027-0007', $this->intencoes('PROT-2027-0007'));
        $this->app->instance(EnviarEmail::class, new class extends EnviarEmail
        {
            public function enviar(string $destinatario, Mailable $mensagem): void
            {
                DesignacaoServico::query()->where('pessoa_id', '!=', 0)->whereHas('encargo', fn ($q) => $q->where('codigo', 'SG'))->update(['status' => 'concluido', 'termino' => now()->subMinute()]);
                parent::enviar($destinatario, $mensagem);
            }
        });
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame('atendida', $this->estadoObrigacao((int) $evento->id, 'CG')['estado']);
        $this->assertSame('pendente', $this->estadoObrigacao((int) $evento->id, 'SG')['estado']);
        $this->assertSame('destinatario_alterado_antes_do_envio', $this->estadoObrigacao((int) $evento->id, 'SG')['motivo']);
        $this->assertSame(1, $this->mailsPara($cg->email));
        $this->assertSame(0, $this->mailsPara($sg->email));
    }

    public function test_consumidor_concorrente_nao_classifica_reserva_ativa_como_desconhecida(): void
    {
        $cg = $this->designar($this->pessoa('CG concorrente'), 'CG', 'Coordenador Geral');
        $sg = $this->designar($this->pessoa('SG concorrente'), 'SG', 'Secretário Geral');
        DesignacaoServico::query()->where('pessoa_id', '!=', $cg->pessoa_id)->whereHas('encargo', fn ($q) => $q->where('codigo', 'CG'))->update(['status' => 'concluido', 'termino' => now()->subMinute()]);
        $evento = $this->evento('PROT-2027-0008', $this->intencoes('PROT-2027-0008'));
        $this->app->instance(EnviarEmail::class, new class extends EnviarEmail
        {
            private bool $ja = false;

            public function enviar(string $destinatario, Mailable $mensagem): void
            {
                if (! $this->ja) {
                    $this->ja = true;
                    app(ConsumirProtocolo::class)->executar('outro-consumidor');
                }
                parent::enviar($destinatario, $mensagem);
            }
        });
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame('atendida', $this->estadoObrigacao((int) $evento->id, 'CG')['estado']);
        $this->assertSame('atendida', $this->estadoObrigacao((int) $evento->id, 'SG')['estado']);
        $this->assertSame(1, $this->mailsPara($cg->email));
        $this->assertSame(1, $this->mailsPara($sg->email));
    }

    public function test_reserva_expirada_antes_do_envio_vira_desconhecida_sem_retry(): void
    {
        $this->prepararGrupoEModelo();
        $this->designar($this->pessoa('CG expirada'), 'CG', 'Coordenador Geral');
        $this->designar($this->pessoa('SG expirada'), 'SG', 'Secretário Geral');
        $evento = $this->evento('PROT-2027-0009', $this->intencoes('PROT-2027-0009'));
        $int = $evento->getAttribute('intencoes');
        foreach ($int as $idx => $item) {
            if (is_array($item) && in_array($item['papel'] ?? null, ['CG', 'SG'], true)) {
                $int[$idx]['protocolo_estado'] = [
                    'evento_id' => (int) $evento->id, 'papel' => $item['papel'], 'protocolo' => 'PROT-2027-0009', 'categoria' => 'acolhimento',
                    'estado' => 'enviando', 'motivo' => 'aguardando_resultado_smtp', 'tentativas' => 1,
                    'mensagens' => ['protocolo:'.$evento->id.':'.$item['papel'].':email:expirado' => ['resultado' => 'enviando', 'destino_hash' => 'expirado']],
                    'reserva_id' => 'reserva-expirada-'.$item['papel'],
                    'reserva_expira_em' => CarbonImmutable::now()->utc()->subMinute()->toIso8601String(),
                ];
            }
        }
        $evento->setAttribute('intencoes', $int);
        $evento->save();
        app(ConsumirProtocolo::class)->executar('teste');
        $this->assertSame('desconhecido', $this->estadoObrigacao((int) $evento->id, 'CG')['estado']);
        $this->assertSame('resultado_interrompido_sem_confirmacao', $this->estadoObrigacao((int) $evento->id, 'CG')['motivo']);
        $this->assertSame(0, count(Mail::sent(AvisoProtocoloMail::class)));
    }
}
