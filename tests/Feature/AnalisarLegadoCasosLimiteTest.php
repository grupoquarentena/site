<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\CorrespondenciaLegado;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class AnalisarLegadoCasosLimiteTest extends TestCase
{
    private LegadoSintetico $legado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->legado->fontes = [LegadoSintetico::fontePadrao()];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor\nLia,10\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
    }

    protected function tearDown(): void
    {
        $this->legado->limpar();
        parent::tearDown();
    }

    public function test_analise_sem_autorizacao_falha_registra_negativa_e_nao_cria_geracao(): void
    {
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $manifestos = glob($this->legado->saida.'/geracoes/*/manifesto.json') ?: [];
        sort($manifestos);
        $sha = (string) hash_file('sha256', end($manifestos));
        DB::enableQueryLog();
        $this->artisan('legado:analisar', [
            '--saida' => $this->legado->saida, '--ancora' => $this->legado->ancora, '--pacote' => 'pacote-sintetico',
            '--entrada' => $this->legado->entrada, '--pacote-sha256' => $sha,
            '--autorizacoes' => $this->legado->autorizacoes, '--operador' => $this->legado->operador,
            '--revisao-esperada' => '1',
        ])->assertFailed();
        $this->assertSame([], DB::getQueryLog());
        $this->assertFileExists($this->legado->ancora.'/negativas.jsonl');
        $this->assertStringContainsString('"acao":"analisar"', (string) file_get_contents($this->legado->ancora.'/negativas.jsonl'));
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');
    }

    public function test_analise_sem_mapa_versionado_e_recusada_e_correspondencia_nao_mais_funde(): void
    {
        $sha = (string) hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json');
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'analisar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-AN'),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'analisar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-AN'),
        ], 'MESA-SINTETICA', false, $sha);
        $this->artisan('legado:analisar', [
            '--saida' => $this->legado->saida, '--ancora' => $this->legado->ancora, '--pacote' => 'pacote-sintetico',
            '--entrada' => $this->legado->entrada, '--pacote-sha256' => $sha,
            '--autorizacoes' => $this->legado->autorizacoes, '--operador' => $this->legado->operador,
            '--revisao-esperada' => '1',
        ])->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');

        $corr = app(CorrespondenciaLegado::class);
        $this->assertSame('lia', $corr->normalizarNome("  LIA\u{00A0} "));
        $this->assertSame('joao', $corr->chaveSemAcento('João'));
        $this->assertSame('5511999999999', $corr->normalizarTelefone('+55 (11) 99999-9999'));
        $cands = $corr->candidatos([
            ['ref' => 'linha:2', 'nome' => 'Lia', 'telefone' => '5511999999999'],
            ['ref' => 'linha:3', 'nome' => 'lia', 'telefone' => '5511999999999'],
        ], ['nome', 'telefone']);
        $this->assertCount(1, $cands);
        $this->assertSame('pendente', $cands[0]['estado']);
        $this->assertSame('baixa', $cands[0]['confianca']);
        $this->assertStringNotContainsString('5511999999999', json_encode($cands));
        $telefoneProibido = $corr->candidatos([
            ['ref' => 'linha:2', 'nome' => 'Lia', 'telefone' => '5511999999999'],
            ['ref' => 'linha:3', 'nome' => 'Lia', 'telefone' => '5511999999999'],
        ], ['nome']);
        $this->assertNotContains('telefone_autorizado', $telefoneProibido[0]['atributos_comparados']);
    }
}
