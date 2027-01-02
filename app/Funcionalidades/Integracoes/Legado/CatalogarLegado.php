<?php

namespace App\Funcionalidades\Integracoes\Legado;

use App\Policies\DiagnosticoLegadoPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class CatalogarLegado
{
    public function __construct(
        private readonly InventarioLegado $inventario,
        private readonly RegistroDiagnostico $registro,
        private readonly DiagnosticoLegadoPolicy $policy,
    ) {}

    /**
     * @param  list<string>  $fontes
     * @return array{manifesto: array<string, mixed>, fontes: int, itens: int, pendencias: int, inventario_completo: bool, estado: string}
     */
    public function executar(
        string $entrada,
        string $saida,
        string $ancora,
        string $autorizacoes,
        string $operador,
        ?string $pacote,
        array $fontes = [],
    ): array {
        if (config('legado.producao_habilitada', false) !== true) {
            throw new DiagnosticoLegadoException('Gates E3-A/F/P/T abertos: catalogação real bloqueada; use ensaio sintético homologado.', 'GATES_ABERTOS');
        }
        if (trim($operador) === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $operador) !== 1 || preg_match('/[A-Za-z]/', $operador) !== 1 || Redator::texto($operador) !== $operador) {
            throw new DiagnosticoLegadoException('Referência de operador inválida.', 'OPERADOR_INVALIDO');
        }
        $entradaReal = GuardaCaminhos::raizExistente($entrada, 'entrada');
        $permsEntrada = fileperms($entradaReal);
        if ($permsEntrada !== false && ($permsEntrada & 0022) !== 0) {
            throw new DiagnosticoLegadoException('Raiz de entrada precisa ser somente leitura para grupo e outros.', 'ENTRADA_GRAVAVEL');
        }
        $saidaValida = GuardaCaminhos::validarRaizDestino($saida, 'saída');
        $ancoraValida = GuardaCaminhos::validarRaizDestino($ancora, 'âncora');
        $saidaCanonica = $this->normalizar($saidaValida);
        $ancoraCanonica = $this->normalizar($ancoraValida);
        $this->garantirForaDaEntrada($saidaCanonica, $entradaReal, 'saída');
        $this->garantirForaDaEntrada($ancoraCanonica, $entradaReal, 'âncora');
        if ($saidaCanonica === $ancoraCanonica || str_starts_with($saidaCanonica.'/', rtrim($ancoraCanonica, '/').'/') || str_starts_with($ancoraCanonica.'/', rtrim($saidaCanonica, '/').'/')) {
            throw new DiagnosticoLegadoException('Saída e custódia independente precisam ser raízes distintas.', 'CAMINHO_INVALIDO');
        }
        $this->garantirRegistroExterno($autorizacoes, [$entradaReal, $saidaCanonica, $ancoraCanonica]);

        $pacoteId = $pacote !== null && trim($pacote) !== ''
            ? $pacote
            : 'legado-'.substr(hash('sha256', $saidaCanonica), 0, 16);
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/', $pacoteId) !== 1 || preg_match('/[A-Za-z]/', $pacoteId) !== 1 || Redator::texto($pacoteId) !== $pacoteId) {
            throw new DiagnosticoLegadoException('Identificador de pacote inválido.', 'PACOTE_INVALIDO');
        }
        $fontes = array_values(array_filter(array_map(static fn (mixed $f): string => trim((string) $f), $fontes), static fn (string $f): bool => $f !== ''));
        $execucaoId = (string) Str::uuid();
        $trilha = app(TrilhaDiagnostico::class);

        try {
            $inventario = $this->inventario->construir(
                $entradaReal,
                $autorizacoes,
                $operador,
                $execucaoId,
                $pacoteId,
                $fontes,
                $trilha,
                $ancoraValida,
            );
        } catch (AutorizacaoLegadoException $e) {
            $this->registro->registrarNegativa($ancoraValida, $pacoteId, [
                'ocorrido_em' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'),
                'pacote_id' => $pacoteId,
                'operador_ref' => $operador,
                'acao' => 'catalogar',
                'resultado' => 'negado',
                'motivo_codigo' => $e->codigo(),
            ]);
            throw $e;
        }

        $revalidacao = $inventario['revalidacao'];
        $metadadosSha = $inventario['metadados_sha256'];
        $integridadeArquivos = $inventario['integridade_arquivos'];
        $arquivosEntrada = $inventario['arquivos_entrada'];
        $revalidar = function () use ($revalidacao, $operador, $autorizacoes, $entradaReal, $saidaValida, $ancoraValida, $saidaCanonica, $ancoraCanonica, $metadadosSha, $integridadeArquivos, $arquivosEntrada, $inventario, $pacoteId): void {
            $agora = CarbonImmutable::now('UTC');
            $raizes = [$entradaReal, $saidaCanonica, $ancoraCanonica];
            foreach ($revalidacao as $item) {
                $auth = $this->policy->autorizar($operador, $item['acao'], $item['fonte_id'], $item['classe_acesso'], $autorizacoes, $raizes, $agora, $metadadosSha);
                if ($auth['autorizacao_id'] !== $item['autorizacao_id'] || $auth['prova_hash'] !== $item['prova_hash']) {
                    throw new AutorizacaoLegadoException('Autorização divergente na gravação.', 'AUTORIZACAO_ESCOPO');
                }
            }
            try {
                $atual = GuardaCaminhos::lerArquivoEstavel($entradaReal.'/fontes.json', (int) (config('legado.limites.bytes_arquivo') ?? 2097152));
            } catch (DiagnosticoLegadoException $e) {
                throw new DiagnosticoLegadoException('Inventário de fontes alterado antes do commit.', $e->codigo());
            }
            if (! hash_equals($metadadosSha, $atual['sha256'])) {
                throw new DiagnosticoLegadoException('Inventário de fontes alterado antes do commit.', 'ARQUIVO_ALTERADO');
            }
            $limite = (int) (config('legado.limites.bytes_arquivo') ?? 2097152);
            try {
                $atuais = GuardaCaminhos::listarArquivos($entradaReal, (int) (config('legado.limites.arquivos') ?? 64));
            } catch (DiagnosticoLegadoException $e) {
                throw new DiagnosticoLegadoException('Composição da entrada alterada antes do commit.', $e->codigo());
            }
            if ($atuais !== $arquivosEntrada) {
                throw new DiagnosticoLegadoException('Composição da entrada alterada antes do commit.', 'ARQUIVO_ALTERADO');
            }
            foreach ($integridadeArquivos as $relativo => $estado) {
                try {
                    $caminho = GuardaCaminhos::resolverRelativoSeguro($entradaReal, $relativo, true);
                } catch (DiagnosticoLegadoException $e) {
                    if (! $estado['presente'] && $e->codigo() === 'ARQUIVO_AUSENTE') {
                        continue;
                    }
                    throw new DiagnosticoLegadoException('Arquivo de entrada alterado antes do commit.', 'ARQUIVO_ALTERADO');
                }
                if (! $estado['presente']) {
                    throw new DiagnosticoLegadoException('Arquivo de entrada alterado antes do commit.', 'ARQUIVO_ALTERADO');
                }
                try {
                    $leitura = GuardaCaminhos::lerArquivoEstavel($caminho, $limite);
                } catch (DiagnosticoLegadoException) {
                    throw new DiagnosticoLegadoException('Arquivo de entrada alterado antes do commit.', 'ARQUIVO_ALTERADO');
                }
                if ($estado['sha256'] !== null) {
                    if (! hash_equals($estado['sha256'], $leitura['sha256'])) {
                        throw new DiagnosticoLegadoException('Arquivo de entrada alterado antes do commit.', 'ARQUIVO_ALTERADO');
                    }
                } elseif ($estado['bytes'] !== null && $estado['bytes'] !== $leitura['bytes']) {
                    throw new DiagnosticoLegadoException('Arquivo de entrada alterado antes do commit.', 'ARQUIVO_ALTERADO');
                }
            }
            if (is_file($ancoraValida.'/'.$pacoteId.'.json')) {
                $anterior = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
                $anteriores = [];
                foreach ((array) ($anterior['artefatos']['inventario'] ?? []) as $itemAnterior) {
                    if (is_string($itemAnterior['item_id'] ?? null)) {
                        $anteriores[$itemAnterior['item_id']] = $itemAnterior;
                    }
                }
                foreach ($inventario['artefatos'] as $artefato) {
                    if ($artefato['id'] !== 'inventario') {
                        continue;
                    }
                    foreach (explode("\n", trim($artefato['conteudo'])) as $linha) {
                        if ($linha === '') {
                            continue;
                        }
                        $novo = json_decode($linha, true);
                        if (! is_array($novo) || ! is_string($novo['item_id'] ?? null)) {
                            continue;
                        }
                        $antigo = $anteriores[$novo['item_id']] ?? null;
                        if ($antigo !== null && is_string($novo['snapshot_sha256'] ?? null) && is_string($antigo['snapshot_sha256'] ?? null)
                            && $novo['snapshot_sha256'] !== $antigo['snapshot_sha256']
                            && ($novo['versao_origem'] ?? null) === ($antigo['versao_origem'] ?? null)) {
                            throw new DiagnosticoLegadoException('Snapshot alterado após a catalogação para a mesma versão de origem.', 'SNAPSHOT_ALTERADO');
                        }
                    }
                }
            }
        };

        $manifesto = $this->registro->publicar(
            $inventario['manifesto_base'],
            $inventario['artefatos'],
            $trilha,
            $saidaValida,
            $ancoraValida,
            $revalidar,
        );

        return [
            'manifesto' => $manifesto,
            'fontes' => $inventario['fontes'],
            'itens' => $inventario['itens'],
            'pendencias' => $inventario['pendencias'],
            'inventario_completo' => $inventario['inventario_completo'],
            'estado' => $inventario['estado'],
        ];
    }

    private function normalizar(string $caminho): string
    {
        $real = realpath($caminho);
        if ($real !== false) {
            return $real;
        }
        $pai = realpath(dirname($caminho));
        if ($pai === false) {
            return rtrim($caminho, '/');
        }

        return rtrim($pai, '/').'/'.basename($caminho);
    }

    private function garantirForaDaEntrada(string $caminho, string $entrada, string $rotulo): void
    {
        if ($caminho === $entrada || str_starts_with($caminho, rtrim($entrada, '/').'/') || str_starts_with($entrada, rtrim($caminho, '/').'/')) {
            throw new DiagnosticoLegadoException("Raiz de {$rotulo} não pode ficar dentro ou conter a entrada.", 'CAMINHO_INSEGURO');
        }
    }

    /**
     * @param  list<string>  $raizes
     */
    private function garantirRegistroExterno(string $autorizacoes, array $raizes): void
    {
        if ($autorizacoes === '' || str_contains($autorizacoes, "\0") || str_contains($autorizacoes, '\\')) {
            throw new AutorizacaoLegadoException('Caminho do registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
        }
        $real = realpath($autorizacoes);
        if ($real === false) {
            throw new AutorizacaoLegadoException('Registro de autorizações ausente.', 'AUTORIZACAO_AUSENTE');
        }
        foreach ($raizes as $raiz) {
            $r = $this->normalizar($raiz);
            if ($real === $r || str_starts_with($real, rtrim($r, '/').'/')) {
                throw new AutorizacaoLegadoException('Registro de autorizações deve ser externo às raízes de dados.', 'AUTORIZACAO_INVALIDA');
            }
        }
    }
}
