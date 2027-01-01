<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\RegistroDiagnostico;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class AnalisarLegadoTest extends TestCase
{
    private LegadoSintetico $legado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->legado->fontes = [LegadoSintetico::fontePadrao()];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor,Data\nLia,abc,2027-01-01\nlia,10,2027-01-01\nRui,20,31/02/2027\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->mapear();
    }

    protected function tearDown(): void
    {
        $this->legado->limpar();
        parent::tearDown();
    }

    private function shaManifesto(): string
    {
        $manifestos = glob($this->legado->saida.'/geracoes/*/manifesto.json') ?: [];
        sort($manifestos);

        return (string) hash_file('sha256', end($manifestos));
    }

    private function mapear(): void
    {
        $sha = $this->shaManifesto();
        $itens = [];
        foreach (file($this->legado->saida.'/geracoes/0001/inventario.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linha) {
            $item = json_decode($linha, true);
            if (! is_array($item)) {
                continue;
            }
            $tipo = (string) $item['tipo'];
            $nome = (string) ($item['coluna_nome'] ?? '');
            $entrada = [
                'item_origem_ids' => [$item['item_id']],
                'tipo' => $nome === 'Data' ? 'data' : ($nome === 'Valor' ? 'decimal' : 'texto'),
                'nulidade' => 'opcional',
                'unidade' => $nome === 'Valor' ? 'BRL' : null,
                'fuso' => $nome === 'Data' ? 'America/Bahia' : null,
                'destinos_logicos' => ['destino:item'],
                'destino_status' => 'proposto',
                'transformacao' => null,
                'referencia_normativa' => 'NORMA',
                'tratamento' => 'mapear',
                'justificativa' => 'mapeamento sintético',
                'aceite_ref' => null,
                'caso_sintetico_ref' => null,
                'categoria_semantica' => $nome === 'Nome' ? 'pessoa' : 'outro',
                'em_triagem' => $nome === 'Nome' ? true : null,
            ];
            if ($tipo === 'formula') {
                $entrada['transformacao'] = ['regra_id' => 'soma_simples', 'versao' => '1.0.0', 'parametros' => []];
                $entrada['caso_sintetico_ref'] = 'CASO-1';
                $entrada['regra_calculo'] = '=SOMA(A2:B2)';
                $entrada['caso_comparacao'] = ['entrada' => '2+3', 'saida_esperada' => 5];
            }
            $itens[] = $entrada;
        }
        $mapa = ['mapa_id' => 'mapa-sintetico', 'versao' => 1, 'pacote_sha256' => $sha, 'fontes' => [['fonte_id' => 'planilha-servidores', 'classe_acesso' => 'servico', 'itens' => $itens]]];
        $arquivo = $this->legado->raiz.'/mapa.json';
        file_put_contents($arquivo, json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        chmod($arquivo, 0600);
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-MAP'),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-MAP'),
        ], 'MESA-SINTETICA', false, $sha);
        $this->artisan('legado:mapear', [
            '--saida' => $this->legado->saida, '--ancora' => $this->legado->ancora, '--pacote' => 'pacote-sintetico',
            '--autorizacoes' => $this->legado->autorizacoes, '--operador' => $this->legado->operador,
            '--mapa' => $arquivo, '--revisao-esperada' => '1', '--motivo' => 'mapa inicial',
        ])->assertSuccessful();
    }

    /** @return array<string, mixed> */
    private function comandoAnalise(): array
    {
        $sha = $this->shaManifesto();
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'analisar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-AN'),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'analisar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-AN'),
        ], 'MESA-SINTETICA', false, $sha);

        return [
            '--saida' => $this->legado->saida, '--ancora' => $this->legado->ancora, '--pacote' => 'pacote-sintetico',
            '--entrada' => $this->legado->entrada, '--pacote-sha256' => $sha,
            '--autorizacoes' => $this->legado->autorizacoes, '--operador' => $this->legado->operador,
            '--revisao-esperada' => '2',
        ];
    }

    public function test_varredura_gera_achados_deterministicos_com_origem_e_sem_banco(): void
    {
        DB::enableQueryLog();
        $this->artisan('legado:analisar', $this->comandoAnalise())
            ->expectsOutputToContain('Análise determinística gravada.')
            ->assertSuccessful();
        $this->assertSame([], DB::getQueryLog());
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(3, $aberto['revisao']);
        $linhas = $aberto['artefatos']['analise'];
        $this->assertNotEmpty($linhas);
        $regras = array_column($linhas, 'regra_id');
        $this->assertContains('VALOR_INVALIDO', $regras);
        $this->assertContains('HOMONIMO_AMBIGUO', $regras);
        foreach ($linhas as $linha) {
            $this->assertStringStartsWith('ACH-', $linha['achado_id']);
            $this->assertSame('pendente', $linha['estado']);
            $this->assertArrayHasKey('localizadores_origem', $linha);
            $this->assertArrayHasKey('snapshot_sha256', $linha);
            $this->assertSame('mapa-sintetico@v1', $linha['mapa_versao']);
        }
        $hom = collect($linhas)->firstWhere('regra_id', 'HOMONIMO_AMBIGUO');
        $this->assertContains('nome_normalizado', $hom['atributos_permitidos_comparados']);
        $this->assertStringNotContainsString('2027-01-01', json_encode($linhas));
        $ordenados = array_column($linhas, 'achado_id');
        $copia = $ordenados;
        sort($copia);
        $this->assertSame($copia, $ordenados);
    }

    public function test_replay_da_mesma_entrada_reproduz_conteudo_e_mudanca_de_revisao_exige_nova_autorizacao(): void
    {
        $this->artisan('legado:analisar', $this->comandoAnalise())->assertSuccessful();
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $conteudo = (string) ($aberto['artefatos_conteudo']['analise'] ?? '');
        $this->assertNotSame('', $conteudo);
        $this->artisan('legado:analisar', $this->comandoAnalise())->assertFailed();
        $this->assertSame($conteudo, (string) app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico')['artefatos_conteudo']['analise']);
    }
}
