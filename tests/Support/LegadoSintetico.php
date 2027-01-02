<?php

namespace Tests\Support;

use App\Funcionalidades\Integracoes\Legado\JsonCanonico;
use Illuminate\Support\Str;

final class LegadoSintetico
{
    public string $raiz;

    public string $entrada;

    public string $saida;

    public string $ancora;

    public string $autorizacoes;

    public string $chave = 'chave-sintetica-legado-3-1';

    public string $operador = 'OP-SINTETICO';

    /** @var list<array<string, mixed>> */
    public array $fontes = [];

    /** @var list<array<string, mixed>> */
    public array $rotinas = [];

    public function __construct()
    {
        $this->raiz = sys_get_temp_dir().'/quarentena-legado-'.Str::random(10);
        @mkdir($this->raiz, 0700, true);
        chmod($this->raiz, 0700);
        $this->entrada = $this->raiz.'/entrada';
        $this->saida = $this->raiz.'/saida';
        $this->ancora = $this->raiz.'/ancora';
        @mkdir($this->entrada, 0700, true);
        chmod($this->entrada, 0700);
        @mkdir($this->raiz.'/autorizacoes', 0700, true);
        chmod($this->raiz.'/autorizacoes', 0700);
        $this->autorizacoes = $this->raiz.'/autorizacoes/autorizacoes.json';
    }

    public static function fontePadrao(string $id = 'planilha-servidores', string $classe = 'servico', string $formato = 'csv'): array
    {
        $arquivo = $id.'.'.$formato;
        $dialeto = $formato === 'csv' ? ['delimitador' => ',', 'aspas' => '"', 'escape' => '"', 'cabecalho' => true] : null;
        $metaArquivo = ['caminho_relativo' => $arquivo, 'formato' => $formato, 'encoding' => 'UTF-8'];
        if ($dialeto !== null) {
            $metaArquivo['dialeto_csv'] = $dialeto;
        }

        return [
            'fonte_id' => $id,
            'tipo' => $formato === 'csv' ? 'sheets' : 'docs',
            'classe_acesso' => $classe,
            'origem_ref' => 'origem-sintetica:'.$id,
            'versao_origem' => 'v1',
            'exportado_em' => '2027-01-01T10:00:00Z',
            'arquivos' => [$metaArquivo],
            'atividade' => [
                'estado' => 'confirmada_ativa',
                'conferido_em' => '2027-01-01T11:00:00Z',
                'evidencia_ref' => 'EV-'.$id,
                'responsavel_ref' => 'RESP-'.$id,
            ],
            'responsavel_ref' => 'RESP-'.$id,
            'formulas' => [
                ['localizador' => 'aba!C2', 'expressao' => '=SOMA(A2:B2)', 'criterio_comparacao' => 'total igual ao detalhe'],
            ],
            'relacionamentos' => [
                ['localizador' => 'rel-1', 'origem' => 'aba!A', 'destino' => 'pessoas!A', 'descricao' => 'vínculo sintético'],
            ],
        ];
    }

    public function adicionarArquivo(string $relativo, string $conteudo, int $modo = 0600): void
    {
        $caminho = $this->entrada.'/'.$relativo;
        $dir = dirname($caminho);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        file_put_contents($caminho, $conteudo);
        chmod($caminho, $modo);
    }

    /**
     * @param  list<array<string, mixed>>  $autorizacoes
     */
    public function assinarAutorizacoes(array $autorizacoes, string $emissor = 'MESA-SINTETICA', bool $incluirMetadados = true, ?string $pacoteSha = null): string
    {
        $ids = array_column($autorizacoes, 'autorizacao_id');
        if ($incluirMetadados && ! in_array('AUT-META', $ids, true)) {
            array_unshift($autorizacoes, self::autorizacao('fontes.json', 'metadados', $this->operador, 'catalogar', '2027-01-01T00:00:00Z', '2027-12-31T23:59:59Z', null, 'AUT-META'));
        }
        $hashMetadados = is_file($this->entrada.'/fontes.json') ? hash_file('sha256', $this->entrada.'/fontes.json') : false;
        if (is_string($hashMetadados)) {
            foreach ($autorizacoes as &$autorizacao) {
                if (! isset($autorizacao['metadados_sha256'])) {
                    $autorizacao['metadados_sha256'] = $hashMetadados;
                }
            }
            unset($autorizacao);
        }
        if ($pacoteSha !== null) {
            foreach ($autorizacoes as &$autorizacao) {
                $autorizacao['pacote_sha256'] ??= $pacoteSha;
            }
            unset($autorizacao);
        }
        $registro = [
            'versao' => '1.0.0',
            'emissor_ref' => $emissor,
            'autorizacoes' => $autorizacoes,
        ];
        $registro['assinatura'] = hash_hmac('sha256', JsonCanonico::codificar($registro), $this->chave);
        @chmod($this->autorizacoes, 0644);
        file_put_contents($this->autorizacoes, json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        chmod($this->autorizacoes, 0444);

        return $this->autorizacoes;
    }

    /** @return array<string, mixed> */
    public static function autorizacao(string $fonteId, string $classe = 'servico', string $operador = 'OP-SINTETICO', string $acao = 'catalogar', string $de = '2027-01-01T00:00:00Z', string $ate = '2027-12-31T23:59:59Z', ?string $revogada = null, string $id = 'AUT-1', string $aprovador = 'APROVADOR-SINTETICO'): array
    {
        return [
            'autorizacao_id' => $id,
            'operador_ref' => $operador,
            'aprovador_ref' => $aprovador,
            'finalidade' => 'diagnostico_legado',
            'fonte_id' => $fonteId,
            'classe_acesso' => $classe,
            'acoes' => [$acao],
            'valida_de' => $de,
            'valida_ate' => $ate,
            'revogada_em' => $revogada,
        ];
    }

    public function gravarMetadados(): void
    {
        $this->adicionarArquivo('fontes.json', json_encode([
            'fontes' => $this->fontes,
            'rotinas' => $this->rotinas,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param array<string, mixed> $opcoes */
    public function comando(array $opcoes = []): array
    {
        return array_merge([
            '--entrada' => $this->entrada,
            '--saida' => $this->saida,
            '--ancora' => $this->ancora,
            '--autorizacoes' => $this->autorizacoes,
            '--operador' => $this->operador,
            '--pacote' => 'pacote-sintetico',
        ], $opcoes);
    }

    /** @return array<string, mixed> */
    public function manifesto(): array
    {
        $caminho = $this->saida.'/geracoes/0001/manifesto.json';
        $conteudo = file_get_contents($caminho);
        if ($conteudo === false) {
            throw new \RuntimeException('Manifesto ausente');
        }
        $dados = json_decode($conteudo, true);
        if (! is_array($dados)) {
            throw new \RuntimeException('Manifesto inválido');
        }

        return $dados;
    }

    /** @return list<array<string, mixed>> */
    public function registros(string $relativo): array
    {
        $caminho = $this->saida.'/'.$relativo;
        $linhas = file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($linhas === false) {
            return [];
        }
        $saida = [];
        foreach ($linhas as $linha) {
            $item = json_decode($linha, true);
            if (is_array($item)) {
                $saida[] = $item;
            }
        }

        return $saida;
    }

    public function limpar(): void
    {
        if (is_dir($this->raiz)) {
            $this->remover($this->raiz);
        }
    }

    private function remover(string $dir): void
    {
        if (is_link($dir) || ! is_dir($dir)) {
            @unlink($dir);

            return;
        }
        @chmod($dir, 0700);
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $this->remover($dir.'/'.$item);
        }
        @rmdir($dir);
    }
}
