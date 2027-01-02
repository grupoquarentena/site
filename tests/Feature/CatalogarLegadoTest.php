<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\DiagnosticoLegadoException;
use App\Funcionalidades\Integracoes\Legado\RegistroDiagnostico;
use App\Funcionalidades\Integracoes\Legado\TrilhaDiagnostico;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class CatalogarLegadoTest extends TestCase
{
    private LegadoSintetico $legado;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-01 12:00:00');
        CarbonImmutable::setTestNow('2027-01-01 12:00:00');
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->legado->limpar();
        parent::tearDown();
    }

    private function prepararFonteCsv(array $extraFonte = [], array $autorizacoes = []): void
    {
        $fonte = array_merge(LegadoSintetico::fontePadrao(), $extraFonte);
        $this->legado->fontes = [$fonte];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "\xEF\xBB\xBFNome,Nome,Valor\nLia,Lia,10\nRui,Rui,20\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes($autorizacoes !== [] ? $autorizacoes : [LegadoSintetico::autorizacao((string) $fonte['fonte_id'], (string) $fonte['classe_acesso'])]);
    }

    public function test_catalogo_completo_offline_com_manifesto_colecoes_trilha_e_sem_banco(): void
    {
        $this->prepararFonteCsv();
        $this->legado->rotinas = [[
            'rotina_id' => 'rotina-envio',
            'fonte_id' => 'planilha-servidores',
            'classe_acesso' => 'servico',
            'origem_ref' => 'n8n-sintetico://rotina',
            'gatilho' => 'agendamento diário 19h',
            'entradas_schema' => ['data' => 'string'],
            'saidas_destinos_refs' => ['destino-sintetico'],
            'dependencias_refs' => ['planilha-servidores'],
            'credencial_refs' => ['ENV_TOKEN_SINTETICO'],
            'criterio_equivalencia' => 'mesmo envio único por dia',
            'criterio_aceite' => 'revisão humana confere o destino',
            'atividade' => ['estado' => 'confirmada_ativa', 'conferido_em' => '2027-01-01T11:00:00Z', 'evidencia_ref' => 'EV-ROT', 'responsavel_ref' => 'RESP-ROT'],
            'responsavel_ref' => 'RESP-ROT',
        ]];
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);

        DB::enableQueryLog();
        $this->artisan('legado:catalogar', $this->legado->comando())
            ->expectsOutputToContain('Diagnóstico catalogado.')
            ->expectsOutputToContain('Inventário completo: sim')
            ->assertSuccessful();
        $this->assertSame([], DB::getQueryLog());

        $manifesto = $this->legado->manifesto();
        $this->assertSame('1.0.0', $manifesto['schema_version']);
        $this->assertSame('parcial', $manifesto['estado']);
        $this->assertTrue($manifesto['inventario_completo']);
        $this->assertSame(1, $manifesto['revisao']);
        $this->assertNull($manifesto['anterior_hash']);
        $this->assertNull($manifesto['mapa_versao']);
        $this->assertSame(['inventario', 'pendencias', 'resumo', 'trilha'], array_column($manifesto['artefatos'], 'id'));
        $this->assertSame([], $manifesto['pendencias_ids']);
        $this->assertNotEmpty($manifesto['autorizacao_refs']);
        $this->assertSame(64, strlen((string) $manifesto['parametros_hash']));

        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $ids = array_column($itens, 'item_id');
        $this->assertContains('planilha-servidores:fonte', $ids);
        $this->assertContains('planilha-servidores:arquivo:0', $ids);
        $this->assertContains('planilha-servidores:aba:0', $ids);
        $this->assertContains('planilha-servidores:coluna:0:0', $ids);
        $this->assertContains('planilha-servidores:coluna:0:1', $ids);
        $this->assertContains('planilha-servidores:formula:0', $ids);
        $this->assertContains('planilha-servidores:relacao:0', $ids);
        $this->assertContains('planilha-servidores:rotina:rotina-envio', $ids);

        $colunas = array_values(array_filter($itens, static fn (array $i): bool => $i['tipo'] === 'coluna'));
        $this->assertCount(3, $colunas);
        $this->assertSame([0, 1], array_slice(array_column($colunas, 'coluna_indice'), 0, 2));
        $this->assertSame(['Nome', 'Nome'], array_slice(array_column($colunas, 'coluna_nome'), 0, 2));

        $arquivo = array_values(array_filter($itens, static fn (array $i): bool => $i['item_id'] === 'planilha-servidores:arquivo:0'))[0];
        $this->assertSame(hash_file('sha256', $this->legado->entrada.'/planilha-servidores.csv'), $arquivo['snapshot_sha256']);
        $this->assertSame(filesize($this->legado->entrada.'/planilha-servidores.csv'), $arquivo['bytes']);
        $this->assertSame('UTF-8', $arquivo['encoding']);
        $this->assertSame('csv', $arquivo['formato']);

        $contagem = $manifesto['contagens_por_fonte'][0];
        $this->assertSame(2, $contagem['linhas_lidas']);
        $this->assertSame(2, $contagem['linhas_analisadas']);
        $this->assertSame(0, $contagem['linhas_com_erro']);
        $this->assertSame(0, $contagem['linhas_nao_analisadas']);
        $this->assertSame('completa', $contagem['cobertura']);
        $this->assertSame(0, $contagem['pendencias']);

        $trilha = $this->legado->registros('geracoes/0001/trilha.jsonl');
        $this->assertGreaterThanOrEqual(3, count($trilha));
        $this->assertSame(1, $trilha[0]['sequencia']);
        $this->assertNull($trilha[0]['anterior_hash']);
        $this->assertSame($trilha[0]['registro_hash'], $trilha[1]['anterior_hash']);
        $this->assertSame('OP-SINTETICO', $trilha[0]['ator_ref']);
        $acoes = array_column($trilha, 'acao');
        $this->assertContains('autorizacao.verificada', $acoes);
        $this->assertContains('leitura', $acoes);
        $this->assertContains('publicacao_preparada', $acoes);
        $this->assertStringNotContainsString('Lia', json_encode($itens, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('Rui', json_encode($itens, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('Lia', file_get_contents($this->legado->saida.'/geracoes/0001/resumo.csv'));
        $this->assertStringNotContainsString('Rui', file_get_contents($this->legado->saida.'/geracoes/0001/resumo.csv'));
        $this->assertSame('0700', substr(sprintf('%o', fileperms($this->legado->saida)), -4));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->legado->saida.'/geracoes/0001/manifesto.json')), -4));

        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame($manifesto['execucao_id'], $aberto['manifesto']['execucao_id']);
        $this->assertCount(count($itens), $aberto['artefatos']['inventario']);
        $this->assertFileExists($this->legado->ancora.'/pacote-sintetico.json');
        $this->assertFileDoesNotExist($this->legado->ancora.'/negativas.jsonl');
    }

    public function test_autorizacao_ausente_vencida_revogada_adulterada_ou_de_outra_classe_negam_e_registram_negativa(): void
    {
        $this->prepararFonteCsv();
        $casos = [
            'ausente' => fn (): array => [LegadoSintetico::autorizacao('fonte-diferente')],
            'vencida' => fn (): array => [LegadoSintetico::autorizacao('planilha-servidores', 'servico', 'OP-SINTETICO', 'catalogar', '2026-12-01T00:00:00Z', '2026-12-02T00:00:00Z')],
            'revogada' => fn (): array => [array_merge(LegadoSintetico::autorizacao('planilha-servidores'), ['revogada_em' => '2027-01-01T10:00:00Z'])],
            'outra_classe' => fn (): array => [LegadoSintetico::autorizacao('planilha-servidores', 'kit')],
            'outra_acao' => fn (): array => [LegadoSintetico::autorizacao('planilha-servidores', 'servico', 'OP-SINTETICO', 'outra_acao')],
            'outro_operador' => fn (): array => [LegadoSintetico::autorizacao('planilha-servidores', 'servico', 'OUTRO-OPERADOR')],
            'autoaprovacao' => fn (): array => [LegadoSintetico::autorizacao('planilha-servidores', 'servico', 'OP-SINTETICO', 'catalogar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-1', 'OP-SINTETICO')],
        ];
        foreach ($casos as $nome => $montar) {
            $this->prepararFonteCsv();
            $autorizacoes = $montar();
            $this->legado->assinarAutorizacoes($autorizacoes);
            $this->artisan('legado:catalogar', $this->legado->comando())
                ->expectsOutputToContain('Catalogação recusada:')
                ->assertFailed();
            $this->assertFileDoesNotExist($this->legado->saida.'/geracoes/0001/manifesto.json', "Caso {$nome} publicou manifesto.");
            $this->assertFileExists($this->legado->ancora.'/negativas.jsonl', "Caso {$nome} não registrou negativa.");
            $this->legado->limpar();
            $this->legado = new LegadoSintetico;
            config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        }
    }

    public function test_autorizacao_adulterada_e_chave_ausente_sao_recusadas(): void
    {
        $this->prepararFonteCsv();
        $conteudo = file_get_contents($this->legado->autorizacoes);
        $this->assertIsString($conteudo);
        chmod($this->legado->autorizacoes, 0644);
        file_put_contents($this->legado->autorizacoes, str_replace('"OP-SINTETICO"', '"OUTRO-OPERADOR"', $conteudo));
        chmod($this->legado->autorizacoes, 0444);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);

        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        config(['legado.chave_verificacao' => null]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
    }

    public function test_janela_de_autorizacao_e_revalidada_no_commit(): void
    {
        $this->prepararFonteCsv();
        $servico = new class extends RegistroDiagnostico
        {
            public function publicar(array $manifestoBase, array $artefatos, TrilhaDiagnostico $trilha, string $dirSaida, string $dirAncora, callable $revalidar): array
            {
                CarbonImmutable::setTestNow('2028-01-02 12:00:00');
                Carbon::setTestNow('2028-01-02 12:00:00');
                $revalidar();

                return [];
            }
        };
        $this->app->instance(RegistroDiagnostico::class, $servico);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
    }

    public function test_entrada_gravavel_saida_publica_traversal_symlink_e_registro_dentro_da_entrada_sao_recusados(): void
    {
        $this->prepararFonteCsv();
        chmod($this->legado->entrada, 0777);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        chmod($this->legado->entrada, 0700);

        mkdir($this->legado->saida, 0755, true);
        chmod($this->legado->saida, 0755);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        rmdir($this->legado->saida);

        $this->artisan('legado:catalogar', $this->legado->comando(['--saida' => $this->legado->entrada.'/saida']))
            ->expectsOutputToContain('Catalogação recusada:')
            ->assertFailed();

        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        symlink($this->legado->entrada.'/planilha-servidores.csv', $this->legado->entrada.'/link.csv');
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
    }

    public function test_snapshot_alterado_com_mesma_versao_e_recusado_e_anterior_preservado(): void
    {
        $this->prepararFonteCsv();
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $hash1 = hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json');
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Nome,Valor\nLia,Lia,11\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertFileDoesNotExist($this->legado->saida.'/geracoes/0002/manifesto.json');
        $this->assertSame($hash1, hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json'));
    }

    public function test_duas_execucoes_encadeiam_revisoes_e_detectam_adulteracao_da_cadeia(): void
    {
        $this->prepararFonteCsv();
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $m1 = $this->legado->manifesto();
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $m2 = json_decode((string) file_get_contents($this->legado->saida.'/geracoes/0002/manifesto.json'), true);
        $this->assertIsArray($m2);
        $this->assertSame(2, $m2['revisao']);
        $this->assertSame(1, $m1['revisao']);
        $this->assertSame(hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json'), $m2['anterior_hash']);
        $this->assertNotSame($m1['execucao_id'], $m2['execucao_id']);

        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(2, $aberto['revisao']);

        $manifesto1 = $this->legado->saida.'/geracoes/0001/manifesto.json';
        chmod($manifesto1, 0600);
        file_put_contents($manifesto1, (string) file_get_contents($manifesto1)."\n");
        chmod($manifesto1, 0600);
        $this->expectException(DiagnosticoLegadoException::class);
        app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
    }

    public function test_geracao_orfa_apos_interrupcao_e_arquivada_sem_sobrescrever_e_retoma_a_cadeia(): void
    {
        $this->prepararFonteCsv();
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        mkdir($this->legado->saida.'/geracoes/0002', 0700, true);
        file_put_contents($this->legado->saida.'/geracoes/0002/marcador.txt', 'geracao-orfa');
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertFileExists($this->legado->saida.'/geracoes/0001/manifesto.json');
        $this->assertFileExists($this->legado->saida.'/geracoes/0002/manifesto.json');
        $orfas = glob($this->legado->saida.'/geracoes/.orfas/0002-*') ?: [];
        $this->assertCount(1, $orfas);
        $this->assertSame('geracao-orfa', file_get_contents($orfas[0].'/marcador.txt'));
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(2, $aberto['revisao']);
    }

    public function test_gate_aberto_emissor_nao_confiavel_prova_gravavel_e_bootstrap_ausente_sao_recusados(): void
    {
        $this->prepararFonteCsv();
        config(['legado.producao_habilitada' => false]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
        config(['legado.producao_habilitada' => true]);

        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')], 'MESA-NAO-CONFIAVEL');
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);

        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')], 'MESA-SINTETICA', false);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);

        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        chmod($this->legado->autorizacoes, 0644);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
        chmod($this->legado->autorizacoes, 0444);
    }
}
