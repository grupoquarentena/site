<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\RegistroDiagnostico;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class MapearLegadoCasosLimiteTest extends TestCase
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

    /** @return array<string, mixed> */
    private function mapaPadrao(): array
    {
        $itens = [];
        foreach (file($this->legado->saida.'/geracoes/0001/inventario.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linha) {
            $item = json_decode($linha, true);
            if (! is_array($item) || in_array($item['tipo'] ?? '', ['fonte', 'arquivo', 'aba'], true)) {
                continue;
            }
            $tipo = (string) $item['tipo'];
            $entrada = [
                'item_origem_ids' => [$item['item_id']],
                'tipo' => 'texto',
                'nulidade' => 'obrigatorio',
                'unidade' => null,
                'fuso' => null,
                'destinos_logicos' => ['destino:campo'],
                'destino_status' => 'proposto',
                'transformacao' => null,
                'referencia_normativa' => 'NORMA',
                'tratamento' => 'mapear',
                'justificativa' => 'preparatório',
                'aceite_ref' => null,
                'caso_sintetico_ref' => null,
                'categoria_semantica' => 'outro',
            ];
            if ($tipo === 'formula') {
                $entrada['transformacao'] = ['regra_id' => 'identidade', 'versao' => '1.0.0', 'parametros' => []];
                $entrada['caso_sintetico_ref'] = 'CASO-1';
            }
            $itens[] = $entrada;
        }

        return ['mapa_id' => 'mapa-sintetico', 'versao' => 1, 'fontes' => [['fonte_id' => 'planilha-servidores', 'classe_acesso' => 'servico', 'itens' => $itens]]];
    }

    /** @param array<string, mixed> $mapa */
    private function arquivoMapa(array $mapa): string
    {
        $arquivo = $this->legado->raiz.'/mapa.json';
        file_put_contents($arquivo, json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        chmod($arquivo, 0600);

        return $arquivo;
    }

    /** @param array<string, mixed> $opcoes */
    private function comando(string $mapa, array $opcoes = []): array
    {
        return array_merge([
            '--saida' => $this->legado->saida,
            '--ancora' => $this->legado->ancora,
            '--pacote' => 'pacote-sintetico',
            '--autorizacoes' => $this->legado->autorizacoes,
            '--operador' => $this->legado->operador,
            '--mapa' => $mapa,
            '--revisao-esperada' => '1',
            '--motivo' => 'teste',
        ], $opcoes);
    }

    /** @param list<array<string, mixed>> $extras */
    private function autorizarMapa(array $extras = []): void
    {
        $this->legado->assinarAutorizacoes(array_merge([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-MAP'),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-MAP'),
        ], $extras), 'MESA-SINTETICA', false);
    }

    public function test_sem_autorizacao_mapear_falha_e_registra_negativa(): void
    {
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-MAP'),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'catalogar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-CAT'),
        ], 'MESA-SINTETICA', false);
        $arquivo = $this->arquivoMapa($this->mapaPadrao());
        $this->artisan('legado:mapear', $this->comando($arquivo))->assertFailed();
        $this->assertFileExists($this->legado->ancora.'/negativas.jsonl');
        $this->assertStringContainsString('AUTORIZACAO', (string) file_get_contents($this->legado->ancora.'/negativas.jsonl'));
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');
    }

    public function test_autorizacao_vencida_revogada_ou_de_outra_classe_falha(): void
    {
        $arquivo = $this->arquivoMapa($this->mapaPadrao());
        foreach ([
            [LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'mapear', '2026-01-01T00:00:00Z', '2026-01-02T00:00:00Z', null, 'AUT-MAP')],
            [LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', '2027-01-01T01:00:00Z', 'AUT-MAP')],
            [LegadoSintetico::autorizacao('planilha-servidores', 'kit', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-MAP')],
        ] as $extras) {
            $this->legado->assinarAutorizacoes(array_merge([
                LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'mapear', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-MAP'),
            ], $extras), 'MESA-SINTETICA', false);
            $this->artisan('legado:mapear', $this->comando($arquivo))->assertFailed();
            $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');
        }
    }

    public function test_mapa_de_outra_fonte_classe_divergente_e_sem_fonte_falham(): void
    {
        $this->autorizarMapa();
        $mapa = $this->mapaPadrao();
        $mapa['fontes'][0]['fonte_id'] = 'outra-fonte';
        $arquivo = $this->arquivoMapa($mapa);
        $this->artisan('legado:mapear', $this->comando($arquivo))->assertFailed();

        $mapa = $this->mapaPadrao();
        $mapa['fontes'][0]['classe_acesso'] = 'kit';
        $arquivo = $this->arquivoMapa($mapa);
        $this->artisan('legado:mapear', $this->comando($arquivo))->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');
    }

    public function test_transformacoes_fora_do_catalogo_ou_com_expressao_sao_recusadas(): void
    {
        $this->autorizarMapa();
        foreach ([
            ['regra_id' => 'eval', 'versao' => '1.0.0', 'parametros' => []],
            ['regra_id' => 'identidade', 'versao' => '9.9.9', 'parametros' => []],
            ['regra_id' => 'identidade', 'versao' => '1.0.0', 'parametros' => [], 'expressao' => 'phpinfo()'],
            ['regra_id' => 'texto_aparado', 'versao' => '1.0.0', 'parametros' => ['sql' => 'DROP TABLE x']],
            ['regra_id' => 'texto_aparado', 'versao' => '1.0.0', 'parametros' => ['tamanho_max' => '10; shell_exec("id")']],
        ] as $transformacao) {
            $mapa = $this->mapaPadrao();
            foreach ($mapa['fontes'][0]['itens'] as $i => $item) {
                if (($item['item_origem_ids'][0] ?? '') === 'planilha-servidores:formula:0') {
                    $mapa['fontes'][0]['itens'][$i]['transformacao'] = $transformacao;
                }
            }
            $arquivo = $this->arquivoMapa($mapa);
            $this->artisan('legado:mapear', $this->comando($arquivo))->assertFailed();
        }
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');
    }

    public function test_regras_semanticas_condicionais_geram_pendencia_ou_recusa(): void
    {
        $this->autorizarMapa();
        $mapa = $this->mapaPadrao();
        foreach ($mapa['fontes'][0]['itens'] as $i => $item) {
            $id = $item['item_origem_ids'][0] ?? '';
            if ($id === 'planilha-servidores:coluna:0:0') {
                $mapa['fontes'][0]['itens'][$i]['categoria_semantica'] = 'contato_z';
            }
            if ($id === 'planilha-servidores:coluna:0:1') {
                $mapa['fontes'][0]['itens'][$i]['nulidade'] = 'nulo_como_zero';
            }
        }
        $arquivo = $this->arquivoMapa($mapa);
        $this->artisan('legado:mapear', $this->comando($arquivo))->assertFailed();

        $mapa = $this->mapaPadrao();
        foreach ($mapa['fontes'][0]['itens'] as $i => $item) {
            $id = $item['item_origem_ids'][0] ?? '';
            if ($id === 'planilha-servidores:coluna:0:1') {
                $mapa['fontes'][0]['itens'][$i]['nulidade'] = 'nulo_como_zero';
            }
        }
        $arquivo = $this->arquivoMapa($mapa);
        $this->artisan('legado:mapear', $this->comando($arquivo))->assertSuccessful();
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $codigos = array_column(json_decode($aberto['artefatos_conteudo']['mapa'], true)['pendencias_mapa'], 'codigo');
        $this->assertContains('NULIDADE_SEM_REGRA', $codigos);

        $mapa = $this->mapaPadrao();
        foreach ($mapa['fontes'][0]['itens'] as $i => $item) {
            if (($item['item_origem_ids'][0] ?? '') === 'planilha-servidores:formula:0') {
                $mapa['fontes'][0]['itens'][$i]['tipo'] = 'data';
                $mapa['fontes'][0]['itens'][$i]['fuso'] = 'UTC';
            }
        }
        $arquivo = $this->arquivoMapa($mapa);
        $this->artisan('legado:mapear', $this->comando($arquivo, ['--revisao-esperada' => '2']))->assertFailed();
    }

    public function test_descarte_aceito_com_aceite_e_sem_pendencia_permanece_auditavel(): void
    {
        $this->autorizarMapa();
        $mapa = $this->mapaPadrao();
        foreach ($mapa['fontes'][0]['itens'] as $i => $item) {
            if (($item['item_origem_ids'][0] ?? '') === 'planilha-servidores:relacao:0') {
                $mapa['fontes'][0]['itens'][$i]['tratamento'] = 'descarte_aceito';
                $mapa['fontes'][0]['itens'][$i]['destinos_logicos'] = [];
                $mapa['fontes'][0]['itens'][$i]['destino_status'] = 'sem_destino';
                $mapa['fontes'][0]['itens'][$i]['aceite_ref'] = 'ACEITE-HUMANO-1';
            }
        }
        $arquivo = $this->arquivoMapa($mapa);
        $this->artisan('legado:mapear', $this->comando($arquivo))->assertSuccessful();
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertTrue($aberto['manifesto']['mapa_completo']);
        $doc = json_decode($aberto['artefatos_conteudo']['mapa'], true);
        $rel = collect($doc['itens'])->firstWhere('item_origem_ids.0', 'planilha-servidores:relacao:0');
        $this->assertSame('descarte_aceito', $rel['tratamento']);
        $this->assertSame('ACEITE-HUMANO-1', $rel['aceite_ref']);
    }
}
