<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\RegistroDiagnostico;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class MapearLegadoTest extends TestCase
{
    private LegadoSintetico $legado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->legado = new LegadoSintetico;
        config([
            'legado.chave_verificacao' => $this->legado->chave,
            'legado.producao_habilitada' => true,
            'legado.emissores_autorizados' => ['MESA-SINTETICA'],
        ]);
        $this->legado->fontes = [LegadoSintetico::fontePadrao()];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor\nLia,10\nRui,20\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
    }

    protected function tearDown(): void
    {
        $this->legado->limpar();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function mapaPadrao(): array
    {
        $linhas = file($this->legado->saida.'/geracoes/0001/inventario.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $itens = [];
        foreach ($linhas as $linha) {
            $item = json_decode($linha, true);
            if (! is_array($item)) {
                continue;
            }
            $tipo = $item['tipo'] ?? '';
            $nome = (string) ($item['coluna_nome'] ?? '');
            $entrada = [
                'item_origem_ids' => [$item['item_id']],
                'tipo' => $tipo === 'coluna' && $nome === 'Valor' ? 'decimal' : 'texto',
                'nulidade' => 'obrigatorio',
                'unidade' => $tipo === 'coluna' && $nome === 'Valor' ? 'BRL' : null,
                'fuso' => null,
                'destinos_logicos' => ['destino:'.($tipo === 'formula' ? 'formula' : ($tipo === 'relacionamento' ? 'vinculo' : 'campo')).':'.$item['item_id']],
                'destino_status' => 'proposto',
                'transformacao' => null,
                'referencia_normativa' => 'NORMA-SINTETICA',
                'tratamento' => 'mapear',
                'justificativa' => 'Mapeamento sintético preparatório.',
                'aceite_ref' => null,
                'caso_sintetico_ref' => null,
                'categoria_semantica' => 'outro',
            ];
            if ($tipo === 'formula') {
                $entrada['transformacao'] = ['regra_id' => 'soma_simples', 'versao' => '1.0.0', 'parametros' => []];
                $entrada['caso_sintetico_ref'] = 'CASO-FORMULA-1';
                $entrada['regra_calculo'] = '=SOMA(A2:B2)';
                $entrada['caso_comparacao'] = ['entrada' => '2+3', 'saida_esperada' => 5];
            }
            $itens[] = $entrada;
        }

        $manifestos = glob($this->legado->saida.'/geracoes/*/manifesto.json') ?: [];
        sort($manifestos);
        $sha = $manifestos === [] ? '' : (string) hash_file('sha256', end($manifestos));

        return [
            'mapa_id' => 'mapa-sintetico',
            'versao' => 1,
            'pacote_sha256' => $sha,
            'fontes' => [['fonte_id' => 'planilha-servidores', 'classe_acesso' => 'servico', 'itens' => $itens]],
        ];
    }

    /** @param array<string, mixed> $mapa */
    private function gravarMapa(array $mapa): string
    {
        $arquivo = $this->legado->raiz.'/mapa.json';
        file_put_contents($arquivo, json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        chmod($arquivo, 0600);

        return $arquivo;
    }

    /** @param array<string, mixed> $opcoes */
    private function comandosMapa(string $mapa, array $opcoes = []): array
    {
        return array_merge([
            '--saida' => $this->legado->saida,
            '--ancora' => $this->legado->ancora,
            '--pacote' => 'pacote-sintetico',
            '--autorizacoes' => $this->legado->autorizacoes,
            '--operador' => $this->legado->operador,
            '--mapa' => $mapa,
            '--revisao-esperada' => '1',
            '--motivo' => 'mapa inicial sintético',
        ], $opcoes);
    }

    private function autorizarMapa(): void
    {
        $manifestos = glob($this->legado->saida.'/geracoes/*/manifesto.json') ?: [];
        sort($manifestos);
        $sha = $manifestos === [] ? null : (string) hash_file('sha256', end($manifestos));
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-MAP'),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-MAP'),
        ], 'MESA-SINTETICA', false, $sha);
    }

    public function test_mapear_completo_registra_mapa_versionado_exemplos_sinteticos_e_sem_banco(): void
    {
        $this->autorizarMapa();
        $arquivo = $this->gravarMapa($this->mapaPadrao());
        DB::enableQueryLog();
        $this->artisan('legado:mapear', $this->comandosMapa($arquivo))
            ->expectsOutputToContain('Mapa: mapa-sintetico@v1 | Revisão do pacote: 2 | Estado: preparatorio')
            ->expectsOutputToContain('Mapa completo: sim')
            ->assertSuccessful();
        $this->assertSame([], DB::getQueryLog());

        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(2, $aberto['revisao']);
        $this->assertSame('mapa-sintetico@v1', $aberto['manifesto']['mapa_versao']);
        $this->assertSame('1.0.0', $aberto['manifesto']['regras_versao']);
        $this->assertTrue($aberto['manifesto']['mapa_completo']);
        $mapa = json_decode($aberto['artefatos_conteudo']['mapa'], true);
        $this->assertSame('preparatorio', $mapa['estado']);
        $this->assertTrue($mapa['mapa_completo']);
        $formula = collect($mapa['itens'])->firstWhere('item_origem_ids.0', 'planilha-servidores:formula:0');
        $this->assertNotNull($formula);
        $this->assertSame('CASO-FORMULA-1', $formula['caso_sintetico_ref']);
        $this->assertSame('2+3', $formula['transformacao']['exemplo_entrada']);
        $this->assertSame(5, $formula['transformacao']['exemplo_saida']);
        $this->assertSame('soma_simples', $formula['transformacao']['regra_id']);
        $this->assertSame('=SOMA(A2:B2)', $formula['regra_calculo']);
        $this->assertTrue($formula['caso_comparacao']['verificado']);
    }

    public function test_mapa_com_relacionamento_omitido_fica_incompleto_com_pendencia(): void
    {
        $this->autorizarMapa();
        $mapa = $this->mapaPadrao();
        $mapa['fontes'][0]['itens'] = array_values(array_filter($mapa['fontes'][0]['itens'], static fn (array $item): bool => ! in_array('planilha-servidores:relacao:0', $item['item_origem_ids'], true)));
        $arquivo = $this->gravarMapa($mapa);
        $this->artisan('legado:mapear', $this->comandosMapa($arquivo))
            ->expectsOutputToContain('Mapa completo: não')
            ->assertSuccessful();
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $mapaDoc = json_decode($aberto['artefatos_conteudo']['mapa'], true);
        $this->assertFalse($mapaDoc['mapa_completo']);
        $this->assertStringContainsString('ITEM_NAO_MAPEADO', json_encode($mapaDoc['pendencias_mapa']));
    }

    public function test_descarte_proposto_e_formula_sem_regra_bloqueiam_completude(): void
    {
        $this->autorizarMapa();
        $mapa = $this->mapaPadrao();
        $coluna = null;
        foreach ($mapa['fontes'][0]['itens'] as $i => $item) {
            if (($item['item_origem_ids'][0] ?? '') === 'planilha-servidores:coluna:0:1') {
                $coluna = $i;
            }
            if (($item['item_origem_ids'][0] ?? '') === 'planilha-servidores:formula:0') {
                $mapa['fontes'][0]['itens'][$i]['transformacao'] = null;
            }
        }
        $this->assertNotNull($coluna);
        $mapa['fontes'][0]['itens'][$coluna]['tratamento'] = 'descarte_proposto';
        $mapa['fontes'][0]['itens'][$coluna]['destinos_logicos'] = [];
        $mapa['fontes'][0]['itens'][$coluna]['destino_status'] = 'sem_destino';
        $arquivo = $this->gravarMapa($mapa);
        $this->artisan('legado:mapear', $this->comandosMapa($arquivo))->assertSuccessful();
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $codigos = array_column(json_decode($aberto['artefatos_conteudo']['mapa'], true)['pendencias_mapa'], 'codigo');
        $this->assertContains('DESCARTE_PROPOSTO_SEM_ACEITE', $codigos);
        $this->assertContains('FORMULA_SEM_REGRA_OU_CASO', $codigos);
    }

    public function test_versao_preserva_historico_e_exige_revisao_esperada_atualizada(): void
    {
        $this->autorizarMapa();
        $arquivo = $this->gravarMapa($this->mapaPadrao());
        $this->artisan('legado:mapear', $this->comandosMapa($arquivo))->assertSuccessful();
        $this->autorizarMapa();
        $mapa = $this->mapaPadrao();
        $mapa['versao'] = 2;
        $arquivo2 = $this->gravarMapa($mapa);
        $this->artisan('legado:mapear', $this->comandosMapa($arquivo2, ['--revisao-esperada' => '2', '--motivo' => 'ajuste']))
            ->expectsOutputToContain('Mapa: mapa-sintetico@v2 | Revisão do pacote: 3')
            ->assertSuccessful();
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(3, $aberto['revisao']);
        $this->assertFileExists($this->legado->saida.'/geracoes/0002/mapa.json');
        $mapa2 = json_decode($aberto['artefatos_conteudo']['mapa'], true);
        $this->assertSame(2, $mapa2['versao']);
        $this->assertSame(hash('sha256', $aberto['artefatos_conteudo']['mapa']), hash_file('sha256', $this->legado->saida.'/geracoes/0003/mapa.json'));
        $this->assertNotSame('', $mapa2['versao_anterior_sha256']);

        $this->autorizarMapa();
        $mapa3 = $this->mapaPadrao();
        $mapa3['versao'] = 3;
        $arquivo3 = $this->gravarMapa($mapa3);
        $this->artisan('legado:mapear', $this->comandosMapa($arquivo3, ['--revisao-esperada' => '2']))->assertFailed();
        $this->artisan('legado:mapear', $this->comandosMapa($arquivo3, ['--revisao-esperada' => '99']))->assertFailed();
    }
}
