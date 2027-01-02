<?php

namespace App\Console\Commands;

use App\Funcionalidades\Comunicacao\ConsumirProtocolo as Servico;
use Illuminate\Console\Command;

class ConsumirProtocolo extends Command
{
    protected $signature = 'comunicacao:avisos-protocolo';

    protected $description = 'Consome obrigações confirmadas de protocolos com avisos privados CG/SG e grupo da Mesa';

    public function handle(Servico $servico): int
    {
        $r = $servico->executar('command');
        $this->info('Eventos: '.$r['eventos'].' · obrigações atendidas: '.$r['obrigacoes_atendidas'].' · avisos de grupo criados: '.$r['mensagens_grupo_criadas']);

        return self::SUCCESS;
    }
}
