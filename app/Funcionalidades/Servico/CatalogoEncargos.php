<?php

namespace App\Funcionalidades\Servico;

use Illuminate\Support\Facades\DB;

class CatalogoEncargos
{
    public const ITENS = [
        ['codigo' => 'CG', 'nome' => 'Coordenador Geral', 'tipo' => 'mesa', 'duracao_quantidade' => 1, 'duracao_unidade' => 'ano', 'responsabilidades' => ['Conduzir a Mesa e as decisões institucionais do grupo', 'Zelar pela consciência coletiva e pelo serviço']],
        ['codigo' => 'SG', 'nome' => 'Secretário Geral', 'tipo' => 'mesa', 'duracao_quantidade' => 1, 'duracao_unidade' => 'ano', 'responsabilidades' => ['Registrar e comunicar as decisões da Mesa', 'Apoiar a coordenação geral do grupo']],
        ['codigo' => 'TR', 'nome' => 'Tesoureiro', 'tipo' => 'mesa', 'duracao_quantidade' => 1, 'duracao_unidade' => 'ano', 'responsabilidades' => ['Cuidar da tesouraria e das prestações de contas do grupo']],
        ['codigo' => 'RSG', 'nome' => 'RSG', 'tipo' => 'mesa', 'duracao_quantidade' => 1, 'duracao_unidade' => 'ano', 'responsabilidades' => ['Responder pelo serviço geral e pela ligação com a irmandade']],
        ['codigo' => 'RSG-SUP', 'nome' => 'RSG Suplente', 'tipo' => 'mesa', 'duracao_quantidade' => 1, 'duracao_unidade' => 'ano', 'responsabilidades' => ['Substituir o RSG somente quando autorizado']],
        ['codigo' => 'CKI', 'nome' => 'Coordenador do Kit Ingresso', 'tipo' => 'mesa', 'duracao_quantidade' => 1, 'duracao_unidade' => 'ano', 'responsabilidades' => ['Coordenar o Kit Ingresso do grupo']],
        ['codigo' => 'MOD', 'nome' => 'Moderador', 'tipo' => 'moderacao', 'duracao_quantidade' => 6, 'duracao_unidade' => 'mes', 'responsabilidades' => ['Moderar as reuniões de serviço e as falas do grupo (função única de moderação)']],
    ];

    /** Garante o catálogo institucional mínimo sem duplicar códigos nem sobrescrever versões existentes. */
    public function garantir(): void
    {
        foreach (self::ITENS as $item) {
            $existente = DB::table('encargos')->where('codigo', $item['codigo'])->first();
            if ($existente === null) {
                DB::table('encargos')->insert([
                    'codigo' => $item['codigo'],
                    'nome' => $item['nome'],
                    'tipo' => $item['tipo'],
                    'ativo' => true,
                    'responsabilidades' => json_encode($item['responsabilidades'], JSON_UNESCAPED_UNICODE),
                    'duracao_quantidade' => $item['duracao_quantidade'],
                    'duracao_unidade' => $item['duracao_unidade'],
                    'decisao_ref' => 'catalogo-inicial',
                    'revisao' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                continue;
            }
            $completar = array_filter([
                'responsabilidades' => $existente->responsabilidades === null ? json_encode($item['responsabilidades'], JSON_UNESCAPED_UNICODE) : null,
                'duracao_quantidade' => $existente->duracao_quantidade === null ? $item['duracao_quantidade'] : null,
                'duracao_unidade' => $existente->duracao_unidade === null ? $item['duracao_unidade'] : null,
                'decisao_ref' => $existente->decisao_ref === null ? 'catalogo-inicial' : null,
            ], fn ($valor) => $valor !== null);
            if ($completar !== []) {
                $completar['updated_at'] = now();
                DB::table('encargos')->where('id', $existente->id)->update($completar);
            }
        }
    }
}
