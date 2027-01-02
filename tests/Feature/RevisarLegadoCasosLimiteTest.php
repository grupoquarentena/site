<?php

namespace Tests\Feature;

use App\Funcionalidades\Integracoes\Legado\DecisaoLegado;
use App\Funcionalidades\Integracoes\Legado\DiagnosticoLegadoException;
use Tests\Support\LegadoSintetico;
use Tests\TestCase;

class RevisarLegadoCasosLimiteTest extends TestCase
{
    public function test_sem_autorizacao_revisar_falha_e_registra_negativa(): void
    {
        $legado = new LegadoSintetico;
        config(['legado.chave_verificacao' => $legado->chave, 'legado.producao_habilitada' => true, 'legado.emissores_autorizados' => ['MESA-SINTETICA']]);
        $legado->fontes = [LegadoSintetico::fontePadrao()];
        $legado->adicionarArquivo('planilha-servidores.csv', "Nome,Valor\nLia,10\n");
        $legado->gravarMetadados();
        $legado->assinarAutorizacoes([LegadoSintetico::autorizacao('planilha-servidores')]);
        $this->artisan('legado:catalogar', $legado->comando())->assertSuccessful();
        $sha = (string) hash_file('sha256', $legado->saida.'/geracoes/0001/manifesto.json');
        $this->artisan('legado:revisar', [
            '--saida' => $legado->saida, '--ancora' => $legado->ancora, '--pacote' => 'pacote-sintetico',
            '--pacote-sha256' => $sha, '--autorizacoes' => $legado->autorizacoes, '--operador' => $legado->operador,
            '--revisao-esperada' => '1', '--achado' => 'ACH-inexistente', '--decisao' => 'adiar',
            '--motivo' => 'teste', '--evidencia' => ['EV-1'], '--chave' => 'CH-X',
        ])->assertFailed();
        $this->assertFileExists($legado->ancora.'/negativas.jsonl');
        $this->assertStringContainsString('"acao":"revisar"', (string) file_get_contents($legado->ancora.'/negativas.jsonl'));
        $this->assertDirectoryDoesNotExist($legado->saida.'/geracoes/0002');
        $legado->limpar();
    }

    public function test_cadeia_de_decisoes_corrompida_ou_reordenada_e_recusada(): void
    {
        $servico = app(DecisaoLegado::class);
        $this->assertSame([], $servico->lerCadeia(''));
        foreach (["{invalido}\n", "{\"sequencia\":2,\"anterior_hash\":null}\n"] as $conteudo) {
            $recusou = false;
            try {
                $servico->lerCadeia($conteudo);
            } catch (DiagnosticoLegadoException $e) {
                $recusou = true;
                $this->assertContains($e->codigo(), ['CADEIA_DECISOES_INVALIDA', 'DECISAO_INVALIDA']);
            }
            $this->assertTrue($recusou);
        }
    }
}
