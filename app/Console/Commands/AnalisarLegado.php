<?php

namespace App\Console\Commands;

use App\Funcionalidades\Integracoes\Legado\DiagnosticoLegadoException;
use App\Funcionalidades\Integracoes\Legado\VarreduraLegado;
use Illuminate\Console\Command;
use Throwable;

class AnalisarLegado extends Command
{
    protected $signature = 'legado:analisar
        {--saida= : Raiz privada do pacote de diagnóstico existente}
        {--ancora= : Raiz privada de custódia independente da cabeça}
        {--pacote= : Identificador opaco do pacote}
        {--entrada= : Raiz somente leitura das cópias autorizadas}
        {--pacote-sha256= : Hash do manifesto atual do pacote}
        {--autorizacoes= : Registro institucional assinado de autorizações}
        {--operador= : Referência opaca do operador real}
        {--revisao-esperada= : Revisão atual do pacote conhecida pelo operador}';

    protected $description = 'Varre inconsistências e homônimos sobre cópias autorizadas, offline, determinística e sem banco operacional';

    public function handle(VarreduraLegado $servico): int
    {
        try {
            $resultado = $servico->executar(
                (string) $this->option('saida'),
                (string) $this->option('ancora'),
                (string) $this->option('pacote'),
                (string) $this->option('entrada'),
                (string) $this->option('pacote-sha256'),
                (string) $this->option('autorizacoes'),
                (string) $this->option('operador'),
                (int) $this->option('revisao-esperada'),
            );
        } catch (DiagnosticoLegadoException $e) {
            $this->error('Análise recusada: '.$e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Falha ao analisar diagnóstico; nenhuma saída foi confirmada.');

            return self::FAILURE;
        }
        $this->info('Análise determinística gravada.');
        $this->line('Análise: '.$resultado['analise_versao'].' | Revisão do pacote: '.$resultado['revisao'].' | Estado: '.$resultado['estado']);
        $this->line('Fontes: '.$resultado['fontes'].' | Achados: '.$resultado['achados']);
        $this->line('Geração confirmada em custódia independente.');

        return self::SUCCESS;
    }
}
