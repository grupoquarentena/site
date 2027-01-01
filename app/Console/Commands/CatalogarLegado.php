<?php

namespace App\Console\Commands;

use App\Funcionalidades\Integracoes\Legado\CatalogarLegado as CatalogarLegadoServico;
use App\Funcionalidades\Integracoes\Legado\DiagnosticoLegadoException;
use Illuminate\Console\Command;
use Throwable;

class CatalogarLegado extends Command
{
    protected $signature = 'legado:catalogar
        {--entrada= : Raiz somente leitura com cópias autorizadas}
        {--saida= : Raiz privada do pacote de diagnóstico}
        {--ancora= : Raiz privada de custódia independente da cabeça}
        {--autorizacoes= : Registro institucional assinado de autorizações}
        {--operador= : Referência opaca do operador real}
        {--pacote= : Identificador opaco do pacote (opcional)}
        {--fonte=* : Restringe a fontes declaradas específicas}';

    protected $description = 'Cataloga fontes e rotinas legadas de cópias autorizadas, offline e sem banco operacional';

    public function handle(CatalogarLegadoServico $servico): int
    {
        $entrada = (string) $this->option('entrada');
        $saida = (string) $this->option('saida');
        $ancora = (string) $this->option('ancora');
        $autorizacoes = (string) $this->option('autorizacoes');
        $operador = (string) $this->option('operador');
        $pacote = $this->option('pacote');
        $fontes = array_values(array_map(static fn (mixed $f): string => (string) $f, (array) $this->option('fonte')));

        try {
            $resultado = $servico->executar(
                $entrada,
                $saida,
                $ancora,
                $autorizacoes,
                $operador,
                is_string($pacote) ? $pacote : null,
                $fontes,
            );
        } catch (DiagnosticoLegadoException $e) {
            $this->error('Catalogação recusada: '.$e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Falha ao catalogar diagnóstico; nenhuma saída foi confirmada.');

            return self::FAILURE;
        }

        $manifesto = $resultado['manifesto'];
        $this->info('Diagnóstico catalogado.');
        $this->line('Pacote: '.$manifesto['pacote_id'].' | Revisão: '.$manifesto['revisao'].' | Estado: '.$manifesto['estado']);
        $this->line('Fontes: '.$resultado['fontes'].' | Itens: '.$resultado['itens'].' | Pendências: '.$resultado['pendencias'].' | Inventário completo: '.($resultado['inventario_completo'] ? 'sim' : 'não'));
        $this->line('Geração confirmada em custódia independente.');

        return self::SUCCESS;
    }
}
