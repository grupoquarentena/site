<?php

namespace App\Console\Commands;

use App\Funcionalidades\Comunicacao\ProgramarDivulgacao as Servico;
use Illuminate\Console\Command;

class ProgramarDivulgacao extends Command
{
    protected $signature = 'comunicacao:divulgacoes';

    protected $description = 'Programa divulgação das ocorrências da agenda na janela configurada';

    public function handle(Servico $servico): int
    {
        $r = $servico->executar('command');
        $this->info('Divulgações criadas: '.$r['criadas']);

        return self::SUCCESS;
    }
}
