<?php

namespace App\Funcionalidades\Integracoes\Legado;

use App\Policies\DiagnosticoLegadoPolicy;
use Carbon\CarbonImmutable;

class PacoteDiagnostico
{
    public function __construct(
        private readonly RegistroDiagnostico $registro,
        private readonly DecisaoLegado $decisao,
        private readonly DiagnosticoLegadoPolicy $policy,
    ) {}

    /**
     * @return array{manifesto: array<string, mixed>, achados: list<array<string, mixed>>, decisoes: list<array<string, mixed>>, relacoes: array<string, list<string>>, resumo: array<string, mixed>}
     */
    public function reabrir(string $saida, string $ancora, string $pacoteId): array
    {
        $aberto = $this->registro->abrir($saida, $ancora, $pacoteId);
        $manifesto = $aberto['manifesto'];
        if (! isset($aberto['artefatos_conteudo']['analise'], $aberto['artefatos_conteudo']['mapa'])) {
            throw new DiagnosticoLegadoException('Pacote sem análise/mapa para reabertura.', 'PACOTE_INCOMPLETO');
        }
        $achados = $aberto['artefatos']['analise'] ?? [];
        $decisoes = $this->decisao->lerCadeia((string) ($aberto['artefatos_conteudo']['decisoes'] ?? ''));
        $relacoes = [];
        foreach ($decisoes as $decisao) {
            if (! is_string($decisao['achado_id'] ?? null) || ! is_array($decisao['candidatos_selecionados_refs'] ?? null)) {
                throw new DiagnosticoLegadoException('Decisão sem alvo válido.', 'CADEIA_DECISOES_INVALIDA');
            }
            if (in_array($decisao['decisao'] ?? null, ['confirmar', 'manter_distinto'], true)) {
                $relacoes[$decisao['achado_id']] = array_values(array_map('strval', $decisao['candidatos_selecionados_refs']));
            }
        }

        return [
            'manifesto' => $manifesto,
            'achados' => $achados,
            'decisoes' => $decisoes,
            'relacoes' => $relacoes,
            'resumo' => [
                'pacote_id' => $manifesto['pacote_id'] ?? null,
                'revisao' => $manifesto['revisao'] ?? null,
                'estado' => $manifesto['estado'] ?? null,
                'mapa_versao' => $manifesto['mapa_versao'] ?? null,
                'regras_versao' => $manifesto['regras_versao'] ?? null,
                'achados' => count($achados),
                'decisoes' => count($decisoes),
                'contagens_por_fonte' => $manifesto['contagens_por_fonte'] ?? [],
            ],
        ];
    }

    /**
     * Exporta pacote protegido em formato aberto (manifesto + artefatos + resumo sanitizado).
     *
     * @return array{destino: string, arquivos: list<string>, revisao: int}
     */
    public function exportar(
        string $saida,
        string $ancora,
        string $pacoteId,
        string $destino,
        string $pacoteSha,
        string $operador,
        string $autorizacoes,
    ): array {
        if (config('legado.producao_habilitada', false) !== true) {
            throw new DiagnosticoLegadoException('Gates E3-A/P/T/H abertos: entrega real bloqueada.', 'GATES_ABERTOS');
        }
        if (preg_match('/^[0-9a-f]{64}$/', $pacoteSha) !== 1) {
            throw new DiagnosticoLegadoException('Manifesto do pacote não vinculado.', 'PACOTE_INVALIDO');
        }
        $saidaValida = GuardaCaminhos::raizExistente($saida, 'saída');
        $ancoraValida = GuardaCaminhos::raizExistente($ancora, 'âncora');
        $raizes = [(string) realpath($saidaValida), (string) realpath($ancoraValida)];
        $this->garantirExterno($autorizacoes, $raizes);
        $agora = CarbonImmutable::now('UTC');
        try {
            $this->policy->autorizar($operador, 'entregar', 'fontes.json', 'metadados', $autorizacoes, $raizes, $agora, null, $pacoteSha);
        } catch (AutorizacaoLegadoException $e) {
            $this->registro->registrarNegativa($ancoraValida, $pacoteId, [
                'ocorrido_em' => $agora->format('Y-m-d\TH:i:s\Z'), 'pacote_id' => $pacoteId,
                'operador_ref' => $operador, 'acao' => 'entregar', 'resultado' => 'negado', 'motivo_codigo' => $e->codigo(),
            ]);
            throw $e;
        }
        $aberto = $this->registro->abrir($saidaValida, $ancoraValida, $pacoteId);
        if ($aberto['manifesto_sha256'] !== $pacoteSha) {
            throw new DiagnosticoLegadoException('Prova não vincula o manifesto atual do pacote.', 'PACOTE_ALTERADO');
        }
        $reaberto = $this->reabrir($saidaValida, $ancoraValida, $pacoteId);
        $destinoReal = GuardaCaminhos::validarRaizDestino($destino, 'destino de entrega');
        foreach ($raizes as $raiz) {
            $d = realpath($destinoReal) ?: rtrim($destinoReal, '/');
            if ($d === $raiz || str_starts_with($d, rtrim($raiz, '/').'/') || str_starts_with($raiz, rtrim($d, '/').'/')) {
                throw new DiagnosticoLegadoException('Destino de entrega deve ser externo ao pacote e à âncora.', 'CAMINHO_INSEGURO');
            }
        }
        if (! is_dir($destinoReal) && ! @mkdir($destinoReal, 0700, true)) {
            throw new DiagnosticoLegadoException('Não foi possível criar destino de entrega.', 'GRAVACAO_FALHA');
        }
        @chmod($destinoReal, 0700);
        $dirArtefatos = $destinoReal.'/artefatos';
        if (! is_dir($dirArtefatos) && ! @mkdir($dirArtefatos, 0700)) {
            throw new DiagnosticoLegadoException('Não foi possível criar artefatos da entrega.', 'GRAVACAO_FALHA');
        }
        GuardaCaminhos::escreverExclusivo($destinoReal.'/manifesto.json', json_encode($aberto['manifesto'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        $arquivos = ['manifesto.json'];
        foreach ($aberto['manifesto']['artefatos'] as $artefato) {
            $id = (string) $artefato['id'];
            $conteudo = $aberto['artefatos_conteudo'][$id] ?? null;
            if (! is_string($conteudo)) {
                throw new DiagnosticoLegadoException('Artefato ausente para entrega.', 'MANIFESTO_INVALIDO');
            }
            $nome = preg_match('/^[a-z0-9][a-z0-9._-]{0,60}$/', $id) === 1 ? $id.'.json' : 'artefato.json';
            if ($artefato['tipo'] === 'csv_resumo') {
                $nome = 'resumo.csv';
            }
            GuardaCaminhos::escreverExclusivo($dirArtefatos.'/'.$nome, $conteudo);
            $arquivos[] = 'artefatos/'.$nome;
        }
        GuardaCaminhos::escreverExclusivo($destinoReal.'/resumo.json', json_encode($reaberto['resumo'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        $arquivos[] = 'resumo.json';

        return ['destino' => $destinoReal, 'arquivos' => $arquivos, 'revisao' => (int) $aberto['revisao']];
    }

    /** @param list<string> $raizes */
    private function garantirExterno(string $autorizacoes, array $raizes): void
    {
        if ($autorizacoes === '' || str_contains($autorizacoes, "\0")) {
            throw new AutorizacaoLegadoException('Registro de autorizações inválido.', 'AUTORIZACAO_INVALIDA');
        }
        $real = realpath($autorizacoes);
        if ($real === false) {
            throw new AutorizacaoLegadoException('Registro de autorizações ausente.', 'AUTORIZACAO_AUSENTE');
        }
        foreach ($raizes as $raiz) {
            if ($real === $raiz || str_starts_with($real, rtrim($raiz, '/').'/')) {
                throw new AutorizacaoLegadoException('Registro de autorizações deve ser externo às raízes de dados.', 'AUTORIZACAO_INVALIDA');
            }
        }
    }
}
