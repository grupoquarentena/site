<?php

namespace App\Jobs;

use App\Funcionalidades\Servico\ConciliarMandatos as ConciliarMandatosServico;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ConciliarMandatos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public ?string $correlacao = null) {}

    public function handle(ConciliarMandatosServico $servico): void
    {
        $servico->concluirVencidos('job', $this->correlacao);
        $servico->processarPendentes('job');
    }
}
