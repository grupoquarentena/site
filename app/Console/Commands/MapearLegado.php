<?php

namespace App\Console\Commands;

use App\Funcionalidades\Integracoes\Legado\DiagnosticoLegadoException;
use App\Funcionalidades\Integracoes\Legado\MapaLegado as MapaLegadoServico;
use Illuminate\Console\Command;
use Throwable;

class MapearLegado extends Command
{
    protected $signature = 'legado:mapear
        {--saida= : Raiz privada do pacote de diagnóstico existente}
        {--ancora= : Raiz privada de custódia independente da cabeça}
        {--pacote= : Identificador opaco do pacote}
        {--autorizacoes= : Registro institucional assinado de autorizações}
        {--operador= : Referência opaca do operador real}
        {--mapa= : Arquivo privado do mapa declarativo candidato}
        {--revisao-esperada= : Revisão atual do pacote conhecida pelo operador}
        {--motivo= : Motivo da versão do mapa}';

    protected $description = 'Valida e grava mapa declarativo versionado contra o inventário do diagnóstico, offline e sem banco operacional';

    public function handle(MapaLegadoServico $servico): int
    {
        $saida = (string) $this->option('saida');
        $ancora = (string) $this->option('ancora');
        $pacote = (string) $this->option('pacote');
        $autorizacoes = (string) $this->option('autorizacoes');
        $operador = (string) $this->option('operador');
        $mapa = (string) $this->option('mapa');
        $revisaoEsperada = (int) $this->option('revisao-esperada');
        $motivo = (string) $this->option('motivo');

        try {
            $resultado = $servico->executar($saida, $ancora, $pacote, $autorizacoes, $operador, $mapa, $revisaoEsperada, $motivo);
        } catch (DiagnosticoLegadoException $e) {
            $this->error('Mapeamento recusado: '.$e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Falha ao mapear diagnóstico; nenhuma saída foi confirmada.');

            return self::FAILURE;
        }

        $this->info('Mapa declarativo gravado.');
        $this->line('Mapa: '.$resultado['mapa_versao'].' | Revisão do pacote: '.$resultado['revisao'].' | Estado: '.$resultado['estado']);
        $this->line('Itens mapeados: '.$resultado['itens_mapeados'].' | Pendências do mapa: '.$resultado['pendencias_mapa'].' | Mapa completo: '.($resultado['mapa_completo'] ? 'sim' : 'não'));
        $this->line('Geração confirmada em custódia independente.');

        return self::SUCCESS;
    }
}
