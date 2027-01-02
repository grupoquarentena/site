<?php

namespace App\Jobs;

use App\Funcionalidades\Comunicacao\EnviarMensagem as ServicoEnviarMensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Job mínimo: carrega apenas o ID da intenção; sem conteúdo, destino ou contato no payload. */
class EnviarMensagem implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $mensagemId) {}

    public function handle(ServicoEnviarMensagem $servico): void
    {
        $servico->processarMensagem($this->mensagemId, 'job');
    }
}
