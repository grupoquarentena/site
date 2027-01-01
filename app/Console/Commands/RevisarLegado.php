<?php

namespace App\Console\Commands;

use App\Funcionalidades\Integracoes\Legado\DecisaoLegado;
use App\Funcionalidades\Integracoes\Legado\DiagnosticoLegadoException;
use Illuminate\Console\Command;
use Throwable;

class RevisarLegado extends Command
{
    protected $signature = 'legado:revisar
        {--saida= : Raiz privada do pacote de diagnóstico}
        {--ancora= : Raiz privada de custódia independente da cabeça}
        {--pacote= : Identificador opaco do pacote}
        {--pacote-sha256= : Hash do manifesto atual do pacote}
        {--autorizacoes= : Registro institucional assinado de autorizações}
        {--operador= : Referência opaca do revisor}
        {--revisao-esperada= : Revisão atual do pacote conhecida pelo revisor}
        {--achado= : Identificador opaco do achado}
        {--decisao= : confirmar|rejeitar|manter_distinto|adiar}
        {--motivo= : Motivo da decisão}
        {--evidencia=* : Referência opaca de evidência}
        {--candidato=* : Referência opaca de candidato selecionado}
        {--chave= : Chave idempotente da decisão}
        {--substitui= : Decisão anterior retificada (opcional)}';

    protected $description = 'Registra decisão humana sobre achado do diagnóstico, com cadeia imutável, idempotência e autorização verificável';

    public function handle(DecisaoLegado $servico): int
    {
        $evidencias = array_values(array_map(static fn (mixed $e): string => (string) $e, (array) $this->option('evidencia')));
        $candidatos = array_values(array_map(static fn (mixed $c): string => (string) $c, (array) $this->option('candidato')));
        $substitui = $this->option('substitui');
        try {
            $resultado = $servico->registrar(
                (string) $this->option('saida'), (string) $this->option('ancora'), (string) $this->option('pacote'),
                (string) $this->option('pacote-sha256'), (string) $this->option('autorizacoes'), (string) $this->option('operador'),
                (int) $this->option('revisao-esperada'), (string) $this->option('achado'), (string) $this->option('decisao'),
                (string) $this->option('motivo'), $evidencias, $candidatos, (string) $this->option('chave'),
                is_string($substitui) && $substitui !== '' ? $substitui : null,
            );
        } catch (DiagnosticoLegadoException $e) {
            $this->error('Revisão recusada: '.$e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Falha ao registrar decisão; nenhuma saída foi confirmada.');

            return self::FAILURE;
        }
        $this->info($resultado['idempotente'] ? 'Decisão idempotente confirmada.' : 'Decisão humana gravada.');
        $this->line('Decisão: '.$resultado['decisao_id'].' | Revisão do pacote: '.$resultado['revisao'].' | Estado: '.$resultado['estado']);

        return self::SUCCESS;
    }
}
