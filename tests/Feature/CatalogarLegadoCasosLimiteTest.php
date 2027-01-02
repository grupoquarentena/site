<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\RegistroDiagnostico;
use App\Funcionalidades\Integracoes\Legado\TrilhaDiagnostico;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class CatalogarLegadoCasosLimiteTest extends TestCase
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

    private function preparar(string $conteudo, array $extraFonte = [], string $arquivo = 'planilha-servidores.csv'): void
    {
        $fonte = array_merge(LegadoSintetico::fontePadrao(), $extraFonte);
        $fonte['arquivos'][0]['caminho_relativo'] = $arquivo;
        $this->legado->fontes = [$fonte];
        $this->legado->adicionarArquivo($arquivo, $conteudo);
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
    }

    private function pendenciaCodigos(): array
    {
        return array_column($this->legado->registros('geracoes/0001/pendencias.jsonl'), 'motivo');
    }

    private function conteudoTodosArtefatos(): string
    {
        $texto = '';
        foreach (glob($this->legado->saida.'/geracoes/0001/*') ?: [] as $arquivo) {
            $texto .= (string) file_get_contents($arquivo);
        }
        $texto .= (string) @file_get_contents($this->legado->ancora.'/pacote-sintetico.json');
        $texto .= (string) @file_get_contents($this->legado->ancora.'/negativas.jsonl');

        return $texto;
    }

    public function test_csv_citado_com_bom_ponto_e_virgula_quebra_de_linha_e_cabecalhos_repetidos(): void
    {
        $this->preparar("\xEF\xBB\xBFNome;Nome;Obs\n\"Lia; A\";Lia;\"linha1\nlinha2\"\nRui;Rui;ok\n", [
            'arquivos' => [['caminho_relativo' => 'planilha-servidores.csv', 'formato' => 'csv', 'encoding' => 'UTF-8', 'dialeto_csv' => ['delimitador' => ';', 'aspas' => '"', 'escape' => '"', 'cabecalho' => true]]],
        ]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $manifesto = $this->legado->manifesto();
        $this->assertTrue($manifesto['inventario_completo']);
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $colunas = array_values(array_filter($itens, static fn (array $i): bool => $i['tipo'] === 'coluna'));
        $this->assertSame(['Nome', 'Nome', 'Obs'], array_column($colunas, 'coluna_nome'));
        $this->assertSame([0, 1, 2], array_column($colunas, 'coluna_indice'));
        $this->assertSame(2, $manifesto['contagens_por_fonte'][0]['linhas_lidas']);
        $this->assertSame(2, $manifesto['contagens_por_fonte'][0]['linhas_analisadas']);
        $this->assertStringNotContainsString('Lia; A', $this->conteudoTodosArtefatos());
        $this->assertStringNotContainsString('linha1', $this->conteudoTodosArtefatos());
    }

    public function test_csv_com_aspas_nao_fechadas_largura_irregular_byte_invalido_e_dialeto_ausente_geram_parcial(): void
    {
        $casos = [
            ["Nome,Valor\n\"Lia,10\n", 'ASPAS_NAO_FECHADAS'],
            ["Nome,Valor\nLia,10\nRui,10,extra\n", 'LARGURA_IRREGULAR'],
            ["Nome,Valor\nLia,\xFF\n", 'BYTES_INVALIDOS'],
            ["Nome,Valor\nLia,10\n", 'DIALETO_NAO_DECLARADO'],
        ];
        foreach ($casos as [$conteudo, $codigo]) {
            $this->preparar($conteudo);
            if ($codigo === 'DIALETO_NAO_DECLARADO') {
                $this->legado->fontes[0]['arquivos'][0]['dialeto_csv'] = null;
                $this->legado->gravarMetadados();
                $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
            }
            $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
            $manifesto = $this->legado->manifesto();
            $this->assertFalse($manifesto['inventario_completo'], $codigo);
            $this->assertStringContainsString($codigo, implode(' ', $this->pendenciaCodigos()), $codigo);
            $this->legado->limpar();
            $this->legado = new LegadoSintetico;
            config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        }
    }

    public function test_csv_invalido_publica_parcial_com_pendencia_e_particao_de_contagens_valida(): void
    {
        $this->preparar("Nome,Valor\nLia,10\nRui,10,extra\n");
        $this->artisan('legado:catalogar', $this->legado->comando())
            ->expectsOutputToContain('Inventário completo: não')
            ->assertSuccessful();
        $manifesto = $this->legado->manifesto();
        $this->assertFalse($manifesto['inventario_completo']);
        $this->assertStringContainsString('LARGURA_IRREGULAR', implode(' ', $this->pendenciaCodigos()));
        $contagem = $manifesto['contagens_por_fonte'][0];
        $this->assertSame(2, $contagem['linhas_lidas']);
        $this->assertSame(1, $contagem['linhas_analisadas']);
        $this->assertSame(1, $contagem['linhas_nao_analisadas']);
        $this->assertSame(1, $contagem['linhas_com_erro']);
        $this->assertSame($contagem['linhas_lidas'], $contagem['linhas_analisadas'] + $contagem['linhas_nao_analisadas']);
        $this->assertSame('parcial', $contagem['cobertura']);
        $this->assertGreaterThanOrEqual(1, $contagem['pendencias']);
    }

    public function test_aspas_nao_fechadas_e_bytes_invalidos_registram_pendencia_sem_perder_itens_conhecidos(): void
    {
        $this->preparar("Nome,Valor\n\"Lia,10\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('ASPAS_NAO_FECHADAS', implode(' ', $this->pendenciaCodigos()));
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $this->assertContains('planilha-servidores:fonte', array_column($itens, 'item_id'));
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);

        $this->preparar("Nome,Valor\nLia,\xFF\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('BYTES_INVALIDOS', implode(' ', $this->pendenciaCodigos()));
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $this->assertNotEmpty($this->legado->registros('geracoes/0001/inventario.jsonl'));
    }

    public function test_limites_de_linhas_celula_linha_arquivo_e_profundidade_json(): void
    {
        $this->preparar("Nome,Valor\nLia,10\nRui,20\nAna,30\n");
        config(['legado.limites.linhas' => 1]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('LIMITE_LINHAS_EXCEDIDO', implode(' ', $this->pendenciaCodigos()));
        $contagem = $this->legado->manifesto()['contagens_por_fonte'][0];
        $this->assertSame(2, $contagem['linhas_lidas']);
        $this->assertSame(1, $contagem['linhas_analisadas']);
        $this->assertSame(1, $contagem['linhas_nao_analisadas']);
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA'], 'legado.limites.linhas' => 10000]);

        $this->preparar("Nome,Valor\nLia,123456789012345678901234567890\n");
        config(['legado.limites.bytes_celula' => 8]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('LIMITE_CELULA_EXCEDIDO', implode(' ', $this->pendenciaCodigos()));
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA'], 'legado.limites.bytes_celula' => 8192]);

        $this->preparar("Nome,Valor\nLia,".str_repeat('x', 200)."\n");
        config(['legado.limites.bytes_linha' => 20]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('LIMITE_LINHA_EXCEDIDO', implode(' ', $this->pendenciaCodigos()));
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA'], 'legado.limites.bytes_linha' => 65536]);

        $this->legado->fontes = [LegadoSintetico::fontePadrao('fonte-json', 'servico', 'json')];
        $this->legado->adicionarArquivo('fonte-json.json', str_repeat('[', 20).'{}'.str_repeat(']', 20));
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('fonte-json')]);
        config(['legado.limites.profundidade_json' => 3]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('JSON_INVALIDO', implode(' ', $this->pendenciaCodigos()));
    }

    public function test_formato_nao_homologado_e_registrado_sem_parser_improvisado_e_sem_vazar_conteudo(): void
    {
        $this->legado->fontes = [[
            'fonte_id' => 'planilha-xls',
            'tipo' => 'sheets',
            'classe_acesso' => 'servico',
            'origem_ref' => 'origem-xls',
            'versao_origem' => 'v1',
            'exportado_em' => '2027-01-01T10:00:00Z',
            'arquivos' => [['caminho_relativo' => 'arquivo.xlsx', 'formato' => 'xlsx', 'encoding' => 'UTF-8']],
            'atividade' => ['estado' => 'confirmada_ativa', 'conferido_em' => '2027-01-01T11:00:00Z', 'evidencia_ref' => 'EV', 'responsavel_ref' => 'RESP'],
            'responsavel_ref' => 'RESP',
        ]];
        $this->legado->adicionarArquivo('arquivo.xlsx', "SEGREDO-XLSX-NAO-ANALISAR\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-xls')]);
        $this->artisan('legado:catalogar', $this->legado->comando())
            ->expectsOutputToContain('Inventário completo: não')
            ->assertSuccessful();
        $this->assertStringContainsString('FORMATO_NAO_HOMOLOGADO', implode(' ', $this->pendenciaCodigos()));
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $arquivo = array_values(array_filter($itens, static fn (array $i): bool => $i['tipo'] === 'arquivo'))[0];
        $this->assertSame(hash_file('sha256', $this->legado->entrada.'/arquivo.xlsx'), $arquivo['snapshot_sha256']);
        $this->assertStringNotContainsString('SEGREDO-XLSX', $this->conteudoTodosArtefatos());
    }

    public function test_atividade_desconhecida_inativa_e_descontinuacao_sem_evidencia_sao_preservadas(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n", ['atividade' => ['estado' => 'desconhecida'], 'exportado_em' => null]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertContains('Atividade desconhecida exige investigação e classificação humana.', $this->pendenciaCodigos());
        $this->assertContains('Data de exportação desconhecida.', $this->pendenciaCodigos());
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $this->assertContains('desconhecida', array_column($itens, 'atividade'));

        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->preparar("Nome,Valor\nLia,10\n", ['atividade' => ['estado' => 'confirmada_inativa', 'conferido_em' => '2027-01-01T11:00:00Z', 'evidencia_ref' => 'EV-INATIVA', 'responsavel_ref' => 'RESP']]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $fonte = array_values(array_filter($itens, static fn (array $i): bool => $i['item_id'] === 'planilha-servidores:fonte'))[0];
        $this->assertSame('confirmada_inativa', $fonte['atividade']);
        $this->assertTrue($this->legado->manifesto()['inventario_completo']);

        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->preparar("Nome,Valor\nLia,10\n", ['atividade' => ['estado' => 'descontinuacao_aceita', 'conferido_em' => null, 'evidencia_ref' => null]]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertContains('Atividade declarada sem evidência, conferência ou responsável completos.', $this->pendenciaCodigos());
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
    }

    public function test_exportacao_ausente_arquivo_nao_declarado_e_rotinas_incompletas(): void
    {
        $fonte = LegadoSintetico::fontePadrao();
        $fonte['arquivos'][0]['caminho_relativo'] = 'sumiu.csv';
        $this->legado->fontes = [$fonte];
        $this->legado->adicionarArquivo('extra-nao-declarado.csv', "A\n1\n");
        $this->legado->rotinas = [
            ['rotina_id' => 'rotina-incompleta', 'fonte_id' => 'planilha-servidores', 'atividade' => ['estado' => 'desconhecida']],
            ['rotina_id' => 'rotina-orfa', 'fonte_id' => 'nao-existe', 'atividade' => ['estado' => 'desconhecida']],
        ];
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $motivos = $this->pendenciaCodigos();
        $this->assertContains('Arquivo de exportação declarado ausente.', $motivos);
        $this->assertContains('Arquivo presente na cópia de entrada não declarado no inventário.', $motivos);
        $this->assertContains('Rotina referencia fonte não declarada.', $motivos);
        $this->assertTrue(count(array_filter($motivos, static fn (string $m): bool => str_contains($m, 'Rotina sem campo obrigatório'))) >= 4);
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $this->assertContains('orfao:rotina:1', array_column($itens, 'item_id'));
    }

    public function test_redacao_de_segredos_e_pii_em_metadados_formulas_rotinas_e_saida(): void
    {
        $fonte = LegadoSintetico::fontePadrao();
        $fonte['origem_ref'] = 'https://usuario:SenhaSuperSecreta@exemplo.invalid/copia';
        $fonte['responsavel_ref'] = 'lia@example.invalid';
        $fonte['atividade']['responsavel_ref'] = '(71) 99999-0000';
        $fonte['formulas'] = [['localizador' => 'CPF 123.456.789-00', 'expressao' => '=HYPERLINK("https://exemplo.invalid/?token=TokenSecreto123")', 'criterio_comparacao' => 'link não é seguido por lia@example.invalid']];
        $fonte['relacionamentos'][0]['descricao'] = 'contato lia@example.invalid telefone (71) 99999-0000';
        $this->legado->fontes = [$fonte];
        $this->legado->rotinas = [[
            'rotina_id' => 'rotina-segredo',
            'fonte_id' => 'planilha-servidores',
            'origem_ref' => 'n8n://fluxo',
            'gatilho' => 'manual (71) 99999-0000',
            'entradas_schema' => ['x' => 'string'],
            'saidas_destinos_refs' => ['destino'],
            'dependencias_refs' => ['dep'],
            'credencial_refs' => ['sk-proj-1234567890abcdef', 'Bearer abc.def.ghi'],
            'criterio_equivalencia' => 'igual',
            'criterio_aceite' => 'aceite CPF 123.456.789-00',
            'atividade' => ['estado' => 'confirmada_ativa', 'conferido_em' => '2027-01-01T11:00:00Z', 'evidencia_ref' => 'EV', 'responsavel_ref' => 'RESP'],
            'responsavel_ref' => 'RESP',
        ]];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor\nLia,\"=HYPERLINK(\"\"https://x?token=TokenSecreto123\"\")\"\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $codigo = Artisan::call('legado:catalogar', $this->legado->comando());
        $this->assertSame(0, $codigo);
        $saida = Artisan::output();
        $this->assertStringNotContainsString('SenhaSuperSecreta', $saida);
        $this->assertStringNotContainsString('TokenSecreto123', $saida);
        $todos = $this->conteudoTodosArtefatos();
        $this->assertStringNotContainsString('SenhaSuperSecreta', $todos);
        $this->assertStringNotContainsString('TokenSecreto123', $todos);
        $this->assertStringNotContainsString('sk-proj-1234567890abcdef', $todos);
        $this->assertStringNotContainsString('abc.def.ghi', $todos);
        $this->assertStringNotContainsString('Lia', $todos);
        $this->assertStringNotContainsString('lia@example.invalid', $todos);
        $this->assertStringNotContainsString('(71) 99999-0000', $todos);
        $this->assertStringNotContainsString('123.456.789-00', $todos);
        $this->assertStringContainsString('[REDIGIDO]', $todos);
        $this->assertStringNotContainsString('=HYPERLINK', (string) file_get_contents($this->legado->saida.'/geracoes/0001/resumo.csv'));
    }

    public function test_json_texto_e_formulas_de_celula_sao_catalogados_sem_executar(): void
    {
        $json = LegadoSintetico::fontePadrao('fonte-json', 'servico', 'json');
        $this->legado->fontes = [
            $json,
            LegadoSintetico::fontePadrao('fonte-texto', 'servico', 'txt'),
        ];
        $this->legado->fontes[1]['arquivos'][0]['formato'] = 'txt';
        $this->legado->fontes[1]['arquivos'][0]['caminho_relativo'] = 'fonte-texto.txt';
        $this->legado->adicionarArquivo('fonte-json.json', json_encode([
            ['Nome' => 'Lia', 'Valor' => '10'],
            ['Nome' => 'Rui', 'Valor' => '20'],
        ]));
        $this->legado->adicionarArquivo('fonte-texto.txt', "linha um\nlinha dois\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fonte-json', 'servico', 'OP-SINTETICO', 'catalogar', '2027-01-01T00:00:00Z', '2027-12-31T23:59:59Z', null, 'AUT-1'),
            LegadoSintetico::autorizacao('fonte-texto', 'servico', 'OP-SINTETICO', 'catalogar', '2027-01-01T00:00:00Z', '2027-12-31T23:59:59Z', null, 'AUT-2'),
        ]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $colunasJson = array_values(array_filter($itens, static fn (array $i): bool => $i['fonte_id'] === 'fonte-json' && $i['tipo'] === 'coluna'));
        $this->assertNotEmpty($colunasJson);
        $this->assertSame(['Nome', 'Valor'], array_column($colunasJson, 'coluna_nome'));
        $contagemTexto = array_values(array_filter($this->legado->manifesto()['contagens_por_fonte'], static fn (array $c): bool => $c['fonte_id'] === 'fonte-texto'))[0];
        $this->assertSame(2, $contagemTexto['linhas_lidas']);
        $this->assertSame(2, $contagemTexto['linhas_analisadas']);

        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->preparar("Nome,Valor\nLia,\"=SOMA(1,2)\"\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $formulas = array_values(array_filter($itens, static fn (array $i): bool => $i['tipo'] === 'formula' && ($i['origem_formula'] ?? '') === 'celula_csv'));
        $this->assertCount(1, $formulas);
        $this->assertContains('Fórmula de célula sem regra de cálculo e caso de comparação declarados.', $this->pendenciaCodigos());
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $this->assertStringNotContainsString('=SOMA', (string) file_get_contents($this->legado->saida.'/geracoes/0001/resumo.csv'));
    }

    public function test_duas_escritas_concorrentes_sao_serializadas_e_mantem_cadeia_integra(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $base = [PHP_BINARY, base_path('artisan'), 'legado:catalogar',
            '--entrada='.$this->legado->entrada,
            '--saida='.$this->legado->saida,
            '--ancora='.$this->legado->ancora,
            '--autorizacoes='.$this->legado->autorizacoes,
            '--operador='.$this->legado->operador,
            '--pacote=pacote-sintetico',
        ];
        $env = ['LEGADO_AUTORIZACAO_CHAVE' => $this->legado->chave, 'LEGADO_EMISSORES_AUTORIZADOS' => 'MESA-SINTETICA', 'LEGADO_PRODUCAO_HABILITADA' => '1', 'PATH' => (string) getenv('PATH'), 'APP_ENV' => 'testing', 'HOME' => (string) getenv('HOME')];
        $processos = [];
        foreach ([0, 1] as $i) {
            $processos[$i] = proc_open($base, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path(), $env);
            $this->assertIsResource($processos[$i]);
            fclose($pipes[$i][0]);
        }
        $saidas = [];
        foreach ([0, 1] as $i) {
            $saidas[$i] = stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]);
            fclose($pipes[$i][1]);
            fclose($pipes[$i][2]);
            $codigo = proc_close($processos[$i]);
            $this->assertSame(0, $codigo, "Processo {$i} falhou: {$saidas[$i]}");
        }
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertGreaterThanOrEqual(1, $aberto['revisao']);
        $this->assertLessThanOrEqual(2, $aberto['revisao']);
        $trilha = $this->legado->registros('geracoes/0001/trilha.jsonl');
        $this->assertNotEmpty($trilha);
        $this->assertSame(1, $trilha[0]['sequencia']);
    }

    public function test_csv_com_caractere_apos_aspas_fechadas_e_fonte_sem_arquivos_sao_pendencia(): void
    {
        $this->preparar("Nome,Valor\n\"Lia\"x,10\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $this->assertStringContainsString('CARACTERE_APOS_ASPAS', implode(' ', $this->pendenciaCodigos()));
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);

        $fonte = LegadoSintetico::fontePadrao();
        unset($fonte['arquivos']);
        $this->legado->fontes = [$fonte];
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $this->assertContains('EXPORTACAO_NAO_DECLARADA', array_column($this->legado->registros('geracoes/0001/pendencias.jsonl'), 'codigo'));
    }

    public function test_csv_com_escape_barra_invertida_e_json_objeto_ou_limites_excedidos_sao_recusados(): void
    {
        $this->preparar('Nome,Valor\nLia,10\n');
        $this->legado->fontes[0]['arquivos'][0]['dialeto_csv']['escape'] = '\\';
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $this->assertStringContainsString('DIALETO_NAO_DECLARADO', implode(' ', $this->pendenciaCodigos()));
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);

        $this->legado->fontes = [LegadoSintetico::fontePadrao('fonte-json', 'servico', 'json')];
        $this->legado->adicionarArquivo('fonte-json.json', '{"objeto":"nao-tabular"}');
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('fonte-json')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('JSON_NAO_TABULAR', implode(' ', $this->pendenciaCodigos()));
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);

        $this->legado->fontes = [LegadoSintetico::fontePadrao('fonte-json', 'servico', 'json')];
        $this->legado->adicionarArquivo('fonte-json.json', '[{"Nome":"12345678901234567890"}]');
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('fonte-json')]);
        config(['legado.limites.bytes_celula' => 5]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('LIMITE_CELULA_EXCEDIDO', implode(' ', $this->pendenciaCodigos()));
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);

        $this->legado->fontes = [LegadoSintetico::fontePadrao('fonte-json', 'servico', 'json')];
        $this->legado->adicionarArquivo('fonte-json.json', '[{"Nome":"Lia","Valor":"10"}]');
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('fonte-json')]);
        config(['legado.limites.bytes_linha' => 8]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('LIMITE_LINHA_EXCEDIDO', implode(' ', $this->pendenciaCodigos()));
    }

    public function test_selecao_de_fonte_nao_sinaliza_arquivos_de_outras_fontes_declaradas_como_nao_declarados(): void
    {
        $a = LegadoSintetico::fontePadrao('planilha-servidores');
        $b = LegadoSintetico::fontePadrao('outra-fonte');
        $this->legado->fontes = [$a, $b];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor\nLia,10\n");
        $this->legado->adicionarArquivo('outra-fonte.csv', "Nome,Valor\nRui,20\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando(['--fonte' => ['planilha-servidores']]))->assertSuccessful();
        $this->assertTrue($this->legado->manifesto()['inventario_completo']);
        $this->assertNotContains('Arquivo presente na cópia de entrada não declarado no inventário.', $this->pendenciaCodigos());
        $itens = $this->legado->registros('geracoes/0001/inventario.jsonl');
        $this->assertSame(['planilha-servidores'], array_values(array_unique(array_column($itens, 'fonte_id'))));
    }

    public function test_inventario_alterado_antes_do_commit_nao_publica_geracao(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $entrada = $this->legado->entrada;
        $this->app->instance(RegistroDiagnostico::class, new class($entrada) extends RegistroDiagnostico
        {
            public function __construct(private readonly string $entrada) {}

            public function publicar(array $manifestoBase, array $artefatos, TrilhaDiagnostico $trilha, string $dirSaida, string $dirAncora, callable $revalidar): array
            {
                $caminho = $this->entrada.'/fontes.json';
                chmod($caminho, 0600);
                file_put_contents($caminho, (string) file_get_contents($caminho)."\n");
                $revalidar();

                return [];
            }
        });
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes');
    }

    public function test_limite_total_de_arquivos_da_entrada_inclui_nao_declarados(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $this->legado->adicionarArquivo('extra1.csv', "A\n1\n");
        $this->legado->adicionarArquivo('extra2.csv', "A\n1\n");
        config(['legado.limites.arquivos' => 2]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
    }

    public function test_outro_pacote_na_mesma_saida_e_recusado_sem_deslocar_geracao_confirmada(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $hash = hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json');
        $this->artisan('legado:catalogar', $this->legado->comando(['--pacote' => 'outro-pacote', '--ancora' => $this->legado->raiz.'/ancora-b']))->assertFailed();
        $this->assertSame($hash, hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json'));
        $this->assertFileDoesNotExist($this->legado->saida.'/geracoes/0002/manifesto.json');
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(1, $aberto['revisao']);
    }

    public function test_mesmo_pacote_com_outra_ancora_na_mesma_saida_e_recusado(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $antes = hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json');
        $this->artisan('legado:catalogar', $this->legado->comando(['--ancora' => $this->legado->raiz.'/ancora-b']))->assertFailed();
        $this->assertSame($antes, hash_file('sha256', $this->legado->saida.'/geracoes/0001/manifesto.json'));
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');
    }

    public function test_arquivo_de_dados_ou_metadados_alterado_antes_do_commit_nao_publica(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $entrada = $this->legado->entrada;
        $this->app->instance(RegistroDiagnostico::class, new class($entrada) extends RegistroDiagnostico
        {
            public function __construct(private readonly string $entrada) {}

            public function publicar(array $manifestoBase, array $artefatos, TrilhaDiagnostico $trilha, string $dirSaida, string $dirAncora, callable $revalidar): array
            {
                $caminho = $this->entrada.'/planilha-servidores.csv';
                chmod($caminho, 0600);
                file_put_contents($caminho, "Nome,Valor\nLia,99\n");
                $revalidar();

                return [];
            }
        });
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes');

        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->preparar("Nome,Valor\nLia,10\n");
        $this->legado->adicionarArquivo('outra-fonte.csv', "Nome,Valor\nRui,20\n");
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        chmod($this->legado->entrada.'/fontes.json', 0600);
        $meta = json_decode((string) file_get_contents($this->legado->entrada.'/fontes.json'), true);
        $meta['fontes'][0]['arquivos'][0]['caminho_relativo'] = 'outra-fonte.csv';
        file_put_contents($this->legado->entrada.'/fontes.json', json_encode($meta));
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes');
    }

    public function test_rotina_de_outra_classe_e_autorizada_antes_de_ler_arquivos_e_tipos_invalidos_geram_pendencia(): void
    {
        $this->legado->fontes = [LegadoSintetico::fontePadrao()];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor\nLia,10\n");
        $this->legado->rotinas = [[
            'rotina_id' => 'rotina-kit', 'fonte_id' => 'planilha-servidores', 'classe_acesso' => 'kit',
            'atividade' => ['estado' => 'confirmada_ativa', 'conferido_em' => '2027-01-01T11:00:00Z', 'evidencia_ref' => 'EV', 'responsavel_ref' => 'RESP'],
        ]];
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes');
        $this->assertFileDoesNotExist($this->legado->ancora.'/auditoria.jsonl');

        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->legado->fontes = [LegadoSintetico::fontePadrao()];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor\nLia,10\n");
        $this->legado->rotinas = [[
            'rotina_id' => 'rotina-invalida', 'fonte_id' => 'planilha-servidores', 'classe_acesso' => 'servico',
            'gatilho' => 123, 'entradas_schema' => [], 'saidas_destinos_refs' => 'nao-e-lista', 'dependencias_refs' => [1, 2],
            'credencial_refs' => [true], 'criterio_equivalencia' => null, 'criterio_aceite' => [],
            'atividade' => ['estado' => 'confirmada_ativa', 'conferido_em' => '2027-01-01T11:00:00Z', 'evidencia_ref' => 'EV', 'responsavel_ref' => 'RESP'],
            'responsavel_ref' => 'RESP',
        ]];
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
        $this->assertStringContainsString('ROTINA_CAMPO_INVALIDO', json_encode($this->legado->registros('geracoes/0001/pendencias.jsonl'), JSON_UNESCAPED_UNICODE));
    }

    public function test_identificadores_com_pii_sao_recusados_e_negativa_com_symlink_falha_fechada(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $this->artisan('legado:catalogar', $this->legado->comando(['--operador' => '12345678901']))->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
        $this->artisan('legado:catalogar', $this->legado->comando(['--pacote' => '12345678901']))->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);
        $this->legado->fontes[0]['fonte_id'] = '12345678901';
        $this->legado->gravarMetadados();
        $this->artisan('legado:catalogar', $this->legado->comando())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->legado->saida);

        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->preparar("Nome,Valor\nLia,10\n");
        mkdir($this->legado->ancora, 0700, true);
        chmod($this->legado->ancora, 0700);
        file_put_contents($this->legado->raiz.'/isca.txt', 'conteudo-intacto');
        symlink($this->legado->raiz.'/isca.txt', $this->legado->ancora.'/negativas.jsonl');
        $this->artisan('legado:catalogar', $this->legado->comando(['--autorizacoes' => $this->legado->autorizacoes, '--operador' => 'OUTRO-OPERADOR']))->assertFailed();
        $this->assertSame('conteudo-intacto', file_get_contents($this->legado->raiz.'/isca.txt'));
        $this->assertDirectoryDoesNotExist($this->legado->saida);
    }

    public function test_json_objeto_com_chave_zero_e_celula_aninhada_sao_recusados(): void
    {
        $this->legado->fontes = [LegadoSintetico::fontePadrao('fonte-json', 'servico', 'json')];
        $this->legado->adicionarArquivo('fonte-json.json', '{"0":{"a":1}}');
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('fonte-json')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('JSON_NAO_TABULAR', implode(' ', $this->pendenciaCodigos()));
        $this->legado->limpar();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);

        $this->legado->fontes = [LegadoSintetico::fontePadrao('fonte-json', 'servico', 'json')];
        $this->legado->adicionarArquivo('fonte-json.json', '[{"Nome":{"aninhado":1}}]');
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('fonte-json')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->assertStringContainsString('CELULA_NAO_HOMOLOGADA', implode(' ', $this->pendenciaCodigos()));
        $this->assertFalse($this->legado->manifesto()['inventario_completo']);
    }

    public function test_falha_da_trilha_ou_publicacao_nao_confirma_geracao_e_preserva_anterior(): void
    {
        $this->preparar("Nome,Valor\nLia,10\n");
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $manifesto1 = $this->legado->saida.'/geracoes/0001/manifesto.json';
        $hash1 = hash_file('sha256', $manifesto1);
        $this->app->bind(TrilhaDiagnostico::class, fn () => new class extends TrilhaDiagnostico
        {
            public function jsonl(): string
            {
                throw new \RuntimeException('falha simulada de trilha');
            }
        });
        $codigo = Artisan::call('legado:catalogar', $this->legado->comando());
        $this->assertSame(1, $codigo);
        $this->assertStringNotContainsString('Diagnóstico catalogado.', Artisan::output());
        $this->assertSame($hash1, hash_file('sha256', $manifesto1));
        $this->assertDirectoryDoesNotExist($this->legado->saida.'/geracoes/0002');
        $this->assertFileExists($this->legado->ancora.'/auditoria.jsonl');
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(1, $aberto['revisao']);
    }
}
