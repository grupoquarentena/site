<?php

namespace App\Console\Commands;

use App\Funcionalidades\Comunicacao\EnviarMensagem as ServicoEnviarMensagem;
use Illuminate\Console\Command;

class EnviarMensagem extends Command
{
    protected $signature = 'comunicacao:mensagens {--limite=50}';

    protected $description = 'Processa intenções pendentes de mensagens institucionais';

    public function handle(ServicoEnviarMensagem $servico): int
    {
        $limite = max(1, min(200, (int) $this->option('limite')));
        $processadas = $servico->processarPendentes($limite);
        $this->info('Mensagens processadas: '.$processadas);

        return self::SUCCESS;
    }
}
