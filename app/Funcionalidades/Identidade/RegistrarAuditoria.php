<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Auditoria;
use Illuminate\Support\Str;

class RegistrarAuditoria
{
    /** @var list<string> */
    private const CAMPOS_SENSIVEIS = ['senha', 'password', 'token', 'secret', 'segredo', 'chave', 'authorization', 'cookie', 'prova'];

    /**
     * @param  array<string, mixed>  $dados
     */
    public function registrar(array $dados): Auditoria
    {
        return Auditoria::query()->create([
            'usuario_id' => $dados['usuario_id'] ?? null,
            'ator_tipo' => $dados['ator_tipo'] ?? 'sistema',
            'ator_referencia' => $dados['ator_referencia'] ?? null,
            'correlacao_id' => $dados['correlacao_id'] ?? (string) Str::uuid(),
            'origem' => $dados['origem'] ?? 'console',
            'ip_origem' => $dados['ip_origem'] ?? null,
            'user_agent' => $dados['user_agent'] ?? null,
            'modulo' => $dados['modulo'] ?? 'identidade',
            'justificativa' => $dados['justificativa'] ?? null,
            'tipo_acesso' => $dados['tipo_acesso'] ?? null,
            'acao' => $dados['acao'],
            'entidade' => $dados['entidade'] ?? null,
            'entidade_id' => $dados['entidade_id'] ?? null,
            'antes_redigido' => self::redigir($dados['antes'] ?? null),
            'depois_redigido' => self::redigir($dados['depois'] ?? null),
            'ocorrido_em' => $dados['ocorrido_em'] ?? now('UTC'),
            'sessao_elevada_id' => $dados['sessao_elevada_id'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $valor
     * @return array<string, mixed>|null
     */
    public static function redigir(?array $valor): ?array
    {
        if ($valor === null) {
            return null;
        }

        $saida = [];
        foreach ($valor as $chave => $item) {
            $chaveNormalizada = mb_strtolower((string) $chave);
            $sensivel = false;
            foreach (self::CAMPOS_SENSIVEIS as $termo) {
                if (str_contains($chaveNormalizada, $termo)) {
                    $sensivel = true;
                    break;
                }
            }

            if ($sensivel) {
                $saida[$chave] = '[redigido]';

                continue;
            }

            $saida[$chave] = is_array($item) ? self::redigir($item) : $item;
        }

        return $saida;
    }
}
