<?php

namespace App\Console\Commands;

use App\Funcionalidades\Comunicacao\ProgramarLembretes as Servico;
use Illuminate\Console\Command;

class ProgramarLembretes extends Command
{
    protected $signature = 'comunicacao:lembretes';

    protected $description = 'Programa marcos de lembrete de mandato e conclusão natural';

    public function handle(Servico $servico): int
    {
        $r = $servico->executar('command');
        $this->info('Lembretes criados: '.$r['criadas'].' | pendências: '.$r['pendencias']);

        return self::SUCCESS;
    }
}
