<?php

namespace App\Funcionalidades\Identidade;

use Illuminate\Support\Facades\DB;

class CatalogoPermissoes
{
    /** Catálogo fechado de capacidades delegáveis; idempotente para instalações por snapshot. */
    public const ITENS = [
        ['chave' => 'gestao_pessoas', 'descricao' => 'Gestão de pessoas', 'dominio' => 'identidade'],
        ['chave' => 'gestao_contas', 'descricao' => 'Gestão de contas', 'dominio' => 'identidade'],
        ['chave' => 'gestao_encargos', 'descricao' => 'Gestão do catálogo de encargos', 'dominio' => 'servico'],
        ['chave' => 'gestao_designacoes', 'descricao' => 'Gestão de designações e manutenção de mandatos', 'dominio' => 'servico'],
        ['chave' => 'gestao_configuracao', 'descricao' => 'Gestão de configuração institucional', 'dominio' => 'comunicacao'],
        ['chave' => 'gestao_agenda', 'descricao' => 'Gestão da agenda de reuniões', 'dominio' => 'reunioes'],
        ['chave' => 'gestao_escala', 'descricao' => 'Gestão da escala da dupla', 'dominio' => 'servico'],
        ['chave' => 'gestao_recepcao', 'descricao' => 'Gestão da recepção e privacidade', 'dominio' => 'comunicacao'],
        ['chave' => 'gestao_atendimento', 'descricao' => 'Gestão do atendimento e triagem', 'dominio' => 'comunicacao'],
    ];

    public function garantir(): void
    {
        foreach (self::ITENS as $item) {
            if (DB::table('permissoes')->where('chave', $item['chave'])->doesntExist()) {
                DB::table('permissoes')->insert($item + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
