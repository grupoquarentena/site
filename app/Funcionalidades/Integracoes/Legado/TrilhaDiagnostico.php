<?php

namespace App\Funcionalidades\Integracoes\Legado;

use Carbon\CarbonImmutable;

class TrilhaDiagnostico
{
    /** @var list<array<string, mixed>> */
    private array $eventos = [];

    public function registrar(string $atorRef, string $acao, string $origem, string $entidadeRef, string $correlacaoId, string $motivo, string $resultado = 'confirmado', ?CarbonImmutable $ocorridoEm = null): void
    {
        $ocorridoEm ??= CarbonImmutable::now('UTC');
        $anterior = $this->eventos === [] ? null : (string) $this->eventos[array_key_last($this->eventos)]['registro_hash'];
        $evento = [
            'sequencia' => count($this->eventos) + 1,
            'anterior_hash' => $anterior,
            'ocorrido_em' => $ocorridoEm->utc()->format('Y-m-d\TH:i:s\Z'),
            'ator_ref' => Redator::texto($atorRef),
            'acao' => $acao,
            'origem' => Redator::texto($origem),
            'entidade_ref' => Redator::texto($entidadeRef),
            'correlacao_id' => Redator::texto($correlacaoId),
            'motivo' => Redator::texto($motivo),
            'resultado' => $resultado,
        ];
        $evento['registro_hash'] = JsonCanonico::hash($evento);
        $this->eventos[] = $evento;
    }

    /** @return list<array<string, mixed>> */
    public function eventos(): array
    {
        return $this->eventos;
    }

    public function jsonl(): string
    {
        $linhas = '';
        foreach ($this->eventos as $evento) {
            $linhas .= JsonCanonico::codificar($evento)."\n";
        }

        return $linhas;
    }

    public function validarJsonl(string $jsonl): void
    {
        $anterior = null;
        $esperada = 1;
        foreach (explode("\n", rtrim($jsonl, "\n")) as $linha) {
            if ($linha === '') {
                continue;
            }
            $evento = json_decode($linha, true, 8);
            if (! is_array($evento) || ($evento['sequencia'] ?? null) !== $esperada || ($evento['anterior_hash'] ?? null) !== $anterior || ! is_string($evento['registro_hash'] ?? null)) {
                throw new DiagnosticoLegadoException('Cadeia de trilha do diagnóstico inválida.', 'TRILHA_CORROMPIDA');
            }
            $hash = $evento['registro_hash'];
            unset($evento['registro_hash']);
            if (! hash_equals($hash, JsonCanonico::hash($evento))) {
                throw new DiagnosticoLegadoException('Cadeia de trilha do diagnóstico inválida.', 'TRILHA_CORROMPIDA');
            }
            $anterior = $hash;
            $esperada++;
        }
        if ($esperada === 1) {
            throw new DiagnosticoLegadoException('Trilha do diagnóstico vazia.', 'TRILHA_CORROMPIDA');
        }
    }
}
