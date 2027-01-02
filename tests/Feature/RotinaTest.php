<?php

namespace Tests\Feature;

use App\Funcionalidades\Comunicacao\AdministrarRotina;
use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Auditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use App\Policies\RotinaPolicy;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Tests\TestCase;

class RotinaTest extends TestCase
{
    private function pessoa(string $nome): Pessoa
    {
        $p = new Pessoa;
        $p->nome_exibicao = $nome;
        $p->ativo = true;
        $p->revisao = 1;
        $p->save();

        return $p;
    }

    private function conta(Pessoa $p): Usuario
    {
        $u = Usuario::query()->create(['pessoa_id' => $p->id, 'email' => 'u-'.Str::random(6).'@example.invalid', 'password' => 'uma-senha-segura', 'ativo' => true]);
        $u->forceFill(['versao_autenticacao' => 1, 'revisao' => 1])->save();

        return $u;
    }

    private function cargo(string $codigo, string $nome, string $tipo = 'mesa'): Encargo
    {
        return Encargo::query()->firstOrCreate(['codigo' => $codigo], ['nome' => $nome, 'tipo' => $tipo, 'ativo' => true]);
    }

    private function designar(Pessoa $p, string $codigo, string $nome, ?string $termino = null): Usuario
    {
        $e = $this->cargo($codigo, $nome);
        DesignacaoServico::query()->create(['pessoa_id' => $p->id, 'encargo_id' => $e->id, 'inicio' => now()->subDay(), 'termino' => $termino ?? now()->addDays(90), 'status' => 'ativo']);

        return $this->conta($p);
    }

    private function rotinas(): void
    {
        RotinaProgramada::query()->create(['chave' => 'divulgacoes_reuniao', 'nome' => 'Divulgação de reuniões', 'ativo' => false, 'agenda' => ['antecedencia_minutos' => 15], 'dono_modulo' => 'comunicacao', 'versao' => 1]);
        RotinaProgramada::query()->create(['chave' => 'lembretes_mandato', 'nome' => 'Lembretes', 'ativo' => false, 'agenda' => ['dias_aviso' => 7], 'dono_modulo' => 'comunicacao', 'versao' => 1]);
        RotinaProgramada::query()->create(['chave' => 'financeiro_fechamento', 'nome' => 'Fechamento sintético', 'ativo' => false, 'agenda' => [], 'dono_modulo' => 'financeiro', 'versao' => 1]);
        RotinaProgramada::query()->create(['chave' => 'kit_entrega', 'nome' => 'Kit sintético', 'ativo' => false, 'agenda' => [], 'dono_modulo' => 'kit', 'versao' => 1]);
    }

    public function test_anonimo_comum_negados_e_matriz_por_dono_sem_heranca(): void
    {
        $this->rotinas();
        $this->get('/admin/rotinas')->assertRedirect(route('entrar.form'));
        $comum = $this->conta($this->pessoa('Comum'));
        $this->actingAs($comum)->get('/admin/rotinas')->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'rotina.acesso.negado', 'usuario_id' => $comum->id]);

        $cg = $this->designar($this->pessoa('CG'), 'CG', 'Coordenador Geral');
        $tr = $this->designar($this->pessoa('Tesouraria'), 'TR', 'Tesoureiro');
        $ck = $this->designar($this->pessoa('Kit'), 'CKI', 'Coordenador Kit');
        $comunicacao = RotinaProgramada::query()->where('chave', 'divulgacoes_reuniao')->firstOrFail();
        $financeiro = RotinaProgramada::query()->where('chave', 'financeiro_fechamento')->firstOrFail();
        $kit = RotinaProgramada::query()->where('chave', 'kit_entrega')->firstOrFail();
        $p = app(RotinaPolicy::class);
        $this->assertTrue($p->editarAgenda($cg, $comunicacao));
        $this->assertTrue($p->editarModelo($cg, $comunicacao));
        $this->assertFalse($p->editarAgenda($cg, $financeiro));
        $this->assertFalse($p->editarModelo($cg, $kit));
        $this->assertTrue($p->editarAgenda($tr, $financeiro));
        $this->assertTrue($p->editarModelo($tr, $financeiro));
        $this->assertFalse($p->editarAgenda($tr, $comunicacao));
        $this->assertFalse($p->editarAgenda($tr, $kit));
        $this->assertTrue($p->editarDestino($ck, $kit));
        $this->assertTrue($p->habilitar($ck, $kit));
        $this->assertFalse($p->editarAgenda($ck, $financeiro));
        $this->assertFalse($p->editarAgenda($ck, $comunicacao));

        $expirado = $this->designar($this->pessoa('TR expirado'), 'TR', 'Tesoureiro', now()->subDay());
        $this->assertFalse($p->editarAgenda($expirado, $financeiro));

        $fake = new class extends Capacidades
        {
            public function pode(int $pessoaId, string $capacidade, ?CarbonInterface $em = null, string $escopoNecessario = 'gestao_completa'): bool
            {
                return $capacidade === 'rotina_agenda';
            }

            public function travarEConfirmarVigencia(int $pessoaId): bool
            {
                return true;
            }
        };
        $sep = new RotinaPolicy($fake);
        $this->assertTrue($sep->editarAgenda($cg, $comunicacao));
        $this->assertFalse($sep->editarModelo($cg, $comunicacao));
        $this->assertFalse($sep->editarDestino($cg, $comunicacao));
        $this->assertFalse($sep->habilitar($cg, $comunicacao));
        $this->assertFalse($sep->disparar($cg, $comunicacao));
    }

    public function test_alterar_versao_trilha_dono_imutavel_revisao_e_falha_de_trilha(): void
    {
        $this->rotinas();
        $cg = $this->designar($this->pessoa('CG'), 'CG', 'Coordenador Geral');
        $servico = app(AdministrarRotina::class);
        $r = $servico->alterar('divulgacoes_reuniao', 'editarAgenda', ['antecedencia_minutos' => 30], 1, $cg);
        $this->assertSame(30, $r->getAttribute('agenda')['antecedencia_minutos']);
        $this->assertSame(2, $r->versao);
        $this->assertDatabaseHas('auditorias', ['acao' => 'rotina.editarAgenda', 'entidade_id' => (string) $r->getKey()]);
        $lemb = $servico->alterar('lembretes_mandato', 'editarAgenda', ['marcos' => [7, 1]], 1, $cg);
        $this->assertSame([1, 7], $lemb->getAttribute('agenda')['marcos']);
        try {
            $servico->alterar('lembretes_mandato', 'editarAgenda', ['marcos' => [99]], 2, $cg);
            $this->fail('Marco fora do catálogo deve ser rejeitado.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            $servico->alterar('divulgacoes_reuniao', 'editarAgenda', ['dono_modulo' => 'financeiro'], 1, $cg);
            $this->fail('dono_modulo arbitrário deve ser rejeitado.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $servico->alterar('divulgacoes_reuniao', 'editarAgenda', ['antecedencia_minutos' => 45], 0, $cg);
            $this->fail('revisão vencida deve conflitar.');
        } catch (ConflitoRevisaoException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(30, RotinaProgramada::query()->where('chave', 'divulgacoes_reuniao')->firstOrFail()->getAttribute('agenda')['antecedencia_minutos']);

        $tr = $this->designar($this->pessoa('Tesouraria'), 'TR', 'Tesoureiro');
        try {
            $servico->alterar('financeiro_fechamento', 'editarAgenda', ['dias_aviso' => 5], 1, $tr);
            $this->fail('Agenda financeira não aceita agenda comum.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $servico->alterar('financeiro_fechamento', 'editarAgenda', [], 1, $cg);
            $this->fail('CG ordinário não pode rotina financeira.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        $servico->alterar('divulgacoes_reuniao', 'editarAgenda', ['antecedencia_minutos' => 20], 2, $cg);
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'rotina.editarAgenda') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        try {
            app(AdministrarRotina::class)->alterar('divulgacoes_reuniao', 'editarAgenda', ['antecedencia_minutos' => 50], 3, $cg);
            $this->fail('Falha de trilha deve reverter.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(20, RotinaProgramada::query()->where('chave', 'divulgacoes_reuniao')->firstOrFail()->getAttribute('agenda')['antecedencia_minutos']);
    }

    public function test_rotas_json_invalido_negacao_kit_e_falha_de_leitura(): void
    {
        $this->rotinas();
        $cg = $this->designar($this->pessoa('CG'), 'CG', 'Coordenador Geral');
        $this->actingAs($cg)->get('/admin/rotinas')->assertOk()->assertSee('Dono: CG/SG')->assertSee('fin');
        $this->actingAs($cg)->post('/admin/rotinas/agenda', ['chave' => 'financeiro_fechamento', 'revisao_esperada' => 1, 'dias_aviso' => 3])->assertForbidden();
        $this->assertDatabaseHas('auditorias', ['acao' => 'rotina.acesso.negado', 'usuario_id' => $cg->id]);
        $this->actingAs($cg)->post('/admin/rotinas/agenda', ['chave' => 'divulgacoes_reuniao', 'revisao_esperada' => 1, 'antecedencia_minutos' => 30])->assertRedirect();
        $this->assertSame(2, RotinaProgramada::query()->where('chave', 'divulgacoes_reuniao')->firstOrFail()->versao);
        $this->actingAs($cg)->post('/admin/rotinas/agenda', ['chave' => 'divulgacoes_reuniao', 'revisao_esperada' => 0, 'antecedencia_minutos' => 45])->assertSessionHasErrors('rotina');
        $this->actingAs($cg)->post('/admin/rotinas/agenda', ['chave' => 'divulgacoes_reuniao', 'revisao_esperada' => 2, 'antecedencia_minutos' => 45, 'dono_modulo' => 'kit'])->assertSessionHasErrors('dono_modulo');
        $this->actingAs($cg)->post('/admin/rotinas/habilitar', ['chave' => 'divulgacoes_reuniao', 'revisao_esperada' => 2, 'ativo' => '1'])->assertSessionHasErrors('rotina');

    }

    public function test_leitura_com_falha_de_trilha_nega_com_503(): void
    {
        $this->rotinas();
        $cg = $this->designar($this->pessoa('CG'), 'CG', 'Coordenador Geral');
        $this->app->instance(RegistrarAuditoria::class, new class extends RegistrarAuditoria
        {
            public function registrar(array $dados): Auditoria
            {
                if (($dados['acao'] ?? null) === 'rotina.listada') {
                    throw new \RuntimeException('trilha falhou');
                }

                return parent::registrar($dados);
            }
        });
        $this->actingAs($cg)->get('/admin/rotinas')->assertStatus(503);
    }
}
