<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\PacoteDiagnostico;
use App\Funcionalidades\Integracoes\Legado\RegistroDiagnostico;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class RevisarLegadoTest extends TestCase
{
    private LegadoSintetico $legado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $this->legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $this->legado->fontes = [LegadoSintetico::fontePadrao()];
        $this->legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor,Data\nLia,10,2027-01-01\nlia,20,2027-01-02\n");
        $this->legado->gravarMetadados();
        $this->legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $this->legado->comando())->assertSuccessful();
        $this->mapear();
        $this->analisar();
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

    /** @return array<string, mixed> */
    private function mapa(): array
    {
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

        return ['mapa_id' => 'mapa-sintetico', 'versao' => 1, 'pacote_sha256' => $this->shaManifesto(), 'fontes' => [['fonte_id' => 'planilha-servidores', 'classe_acesso' => 'servico', 'itens' => $itens]]];
    }

    /** @param array<string, mixed> $mapa */
    private function gravarMapa(array $mapa): string
    {
        $arquivo = $this->legado->raiz.'/mapa.json';
        file_put_contents($arquivo, json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        chmod($arquivo, 0600);

        return $arquivo;
    }

    private function mapear(): void
    {
        $sha = $this->shaManifesto();
        $arquivo = $this->gravarMapa($this->mapa());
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

    private function analisar(): void
    {
        $sha = $this->shaManifesto();
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, 'analisar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-AN'),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, 'analisar', '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-AN'),
        ], 'MESA-SINTETICA', false, $sha);
        $this->artisan('legado:analisar', [
            '--saida' => $this->legado->saida, '--ancora' => $this->legado->ancora, '--pacote' => 'pacote-sintetico',
            '--entrada' => $this->legado->entrada, '--pacote-sha256' => $sha,
            '--autorizacoes' => $this->legado->autorizacoes, '--operador' => $this->legado->operador,
            '--revisao-esperada' => '2',
        ])->assertSuccessful();
    }

    private function autorizarRevisar(string $acao = 'revisar'): string
    {
        $sha = $this->shaManifesto();
        $this->legado->assinarAutorizacoes([
            LegadoSintetico::autorizacao('fontes.json', 'metadados', $this->legado->operador, $acao, '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-META-'.$acao),
            LegadoSintetico::autorizacao('planilha-servidores', 'servico', $this->legado->operador, $acao, '2027-01-01T00:00:00Z', '2027-01-02T00:00:00Z', null, 'AUT-'.$acao),
        ], 'MESA-SINTETICA', false, $sha);

        return $sha;
    }

    /** @param array<string, mixed> $opcoes */
    private function comandoDecisao(string $sha, array $opcoes = []): array
    {
        return array_merge([
            '--saida' => $this->legado->saida, '--ancora' => $this->legado->ancora, '--pacote' => 'pacote-sintetico',
            '--pacote-sha256' => $sha, '--autorizacoes' => $this->legado->autorizacoes, '--operador' => $this->legado->operador,
            '--revisao-esperada' => '3', '--achado' => $this->achadoHomonimo(), '--decisao' => 'confirmar',
            '--motivo' => 'revisão humana sintética', '--evidencia' => ['EV-1'], '--candidato' => ['linha:2'], '--chave' => 'CH-1',
        ], $opcoes);
    }

    private function achadoHomonimo(): string
    {
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        foreach ($aberto['artefatos']['analise'] as $achado) {
            if (($achado['regra_id'] ?? null) === 'HOMONIMO_AMBIGUO') {
                return (string) $achado['achado_id'];
            }
        }
        $this->fail('Achado homônimo não produzido.');
    }

    public function test_decisao_humana_confirmar_sem_merge_idempotencia_e_exportacao_reabrem_relacoes(): void
    {
        $sha = $this->autorizarRevisar();
        DB::enableQueryLog();
        $this->artisan('legado:revisar', $this->comandoDecisao($sha))
            ->expectsOutputToContain('Decisão humana gravada.')
            ->expectsOutputToContain('Revisão do pacote: 4')
            ->assertSuccessful();
        $this->assertSame([], DB::getQueryLog());
        $aberto = app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(4, $aberto['revisao']);
        $decisoes = $aberto['artefatos']['decisoes'];
        $this->assertCount(1, $decisoes);
        $cadeia = $decisoes[0];
        $this->assertSame(1, $cadeia['sequencia']);
        $this->assertNull($cadeia['anterior_hash']);
        $this->assertSame(['linha:2'], $cadeia['candidatos_selecionados_refs']);
        $this->assertSame('confirmar', $cadeia['decisao']);
        $this->assertSame('AUT-revisar', (string) $cadeia['autorizacao_ref']);
        $this->assertNotEmpty($cadeia['registro_hash']);

        $sha2 = $this->autorizarRevisar();
        $this->artisan('legado:revisar', $this->comandoDecisao($sha2, ['--revisao-esperada' => '4']))->expectsOutputToContain('Decisão idempotente confirmada.')->assertSuccessful();
        $this->assertSame(4, app(RegistroDiagnostico::class)->abrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico')['revisao']);
        $this->artisan('legado:revisar', $this->comandoDecisao($sha2, ['--revisao-esperada' => '4', '--motivo' => 'divergente']))->assertFailed();
        $this->artisan('legado:revisar', $this->comandoDecisao($sha2, ['--revisao-esperada' => '4', '--chave' => 'CH-2', '--candidato' => ['linha:99']]))->assertFailed();

        $shaExport = $this->autorizarRevisar('entregar');
        $destino = $this->legado->raiz.'/entrega';
        $res = app(PacoteDiagnostico::class)->exportar($this->legado->saida, $this->legado->ancora, 'pacote-sintetico', $destino, $shaExport, $this->legado->operador, $this->legado->autorizacoes);
        $this->assertFileExists($destino.'/manifesto.json');
        $this->assertFileExists($destino.'/resumo.json');
        $this->assertFileExists($destino.'/artefatos/decisoes.json');
        $this->assertSame(4, $res['revisao']);
        $reaberto = app(PacoteDiagnostico::class)->reabrir($this->legado->saida, $this->legado->ancora, 'pacote-sintetico');
        $this->assertSame(['linha:2'], $reaberto['relacoes'][$this->achadoHomonimo()]);
        $this->assertStringNotContainsString('Lia', json_encode($reaberto['resumo']));
    }
}
