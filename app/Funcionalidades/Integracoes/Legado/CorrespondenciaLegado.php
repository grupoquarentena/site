<?php

namespace App\Funcionalidades\Integracoes\Legado;

final class CorrespondenciaLegado
{
    public function normalizarNome(string $valor): string
    {
        $texto = class_exists(\Normalizer::class) ? (string) \Normalizer::normalize($valor, \Normalizer::FORM_C) : $valor;
        $texto = preg_replace('/[\x{00A0}\x{2000}-\x{200B}\x{202F}\x{3000}]/u', ' ', $texto) ?? $texto;
        $texto = preg_replace('/\s+/u', ' ', trim($texto)) ?? $texto;

        return mb_strtolower($texto, 'UTF-8');
    }

    public function chaveSemAcento(string $valor): string
    {
        $norm = $this->normalizarNome($valor);
        $decomposto = class_exists(\Normalizer::class) ? (string) \Normalizer::normalize($norm, \Normalizer::FORM_D) : $norm;
        $sem = preg_replace('/\p{Mn}+/u', '', $decomposto) ?? $decomposto;

        return mb_strtolower($sem, 'UTF-8');
    }

    public function normalizarTelefone(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $digitos = preg_replace('/\D+/', '', $valor) ?? '';

        return strlen($digitos) >= 10 && strlen($digitos) <= 15 ? $digitos : null;
    }

    public function telefoneAutorizado(mixed $telefone): bool
    {
        return is_string($telefone) && $this->normalizarTelefone($telefone) !== null;
    }

    public function mesmoNomeNormalizado(string $a, string $b): bool
    {
        return $this->normalizarNome($a) === $this->normalizarNome($b);
    }

    /**
     * Sugere candidatos sem consolidar identidade; atributos não permitidos são omitidos.
     *
     * @param  list<array{ref: string, nome: mixed, telefone?: mixed}>  $registros
     * @param  list<string>  $atributosPermitidos
     * @return list<array{candidato_refs: list<string>, atributos_comparados: list<string>, razoes: list<string>, confianca: string, estado: string}>
     */
    public function candidatos(array $registros, array $atributosPermitidos = ['nome']): array
    {
        $usarTelefone = in_array('telefone', $atributosPermitidos, true);
        $grupos = [];
        foreach ($registros as $registro) {
            $nome = is_string($registro['nome'] ?? null) ? $this->normalizarNome($registro['nome']) : '';
            if ($nome === '') {
                continue;
            }
            $grupos[$nome][] = $registro;
        }
        $saida = [];
        foreach ($grupos as $nome => $grupo) {
            if (count($grupo) < 2) {
                continue;
            }
            $refs = [];
            $originais = [];
            foreach ($grupo as $registro) {
                $refs[] = (string) $registro['ref'];
                $originais[] = (string) $registro['nome'];
            }
            sort($refs);
            $atributos = ['nome_normalizado'];
            $razoes = ['grafia semelhante após NFKC/trim/espaços/casefold'];
            if (count(array_unique($originais)) > 1) {
                $razoes[] = 'texto nominal original diverge; homônimo permanece separado e pendente';
            }
            if ($usarTelefone) {
                $telefones = [];
                foreach ($grupo as $registro) {
                    $tel = $this->normalizarTelefone(is_string($registro['telefone'] ?? null) ? $registro['telefone'] : null);
                    if ($tel !== null) {
                        $telefones[] = $tel;
                    }
                }
                if ($telefones !== []) {
                    $atributos[] = 'telefone_autorizado';
                    $razoes[] = count(array_unique($telefones)) === 1 ? 'telefone igual no escopo autorizado (não confirma identidade)' : 'telefones divergentes no escopo autorizado';
                }
            }
            $saida[] = [
                'candidato_refs' => $refs,
                'atributos_comparados' => $atributos,
                'razoes' => $razoes,
                'confianca' => 'baixa',
                'estado' => 'pendente',
            ];
        }
        usort($saida, static fn (array $a, array $b): int => strcmp(implode('|', $a['candidato_refs']), implode('|', $b['candidato_refs'])));

        return $saida;
    }
}
