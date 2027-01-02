<?php

use App\Jobs\ConciliarMandatos;
use Illuminate\Support\Facades\Schedule;

// Rotinas de domínio serão definidas nas Stories. Evitar tarefas fictícias.
// Manutenção de mandatos: conclui vencidos (D2) e aplica confirmações pendentes de forma idempotente.
Schedule::job(new ConciliarMandatos)->everyFiveMinutes()->withoutOverlapping();
Schedule::command('comunicacao:mensagens')->everyMinute()->withoutOverlapping();
Schedule::command('comunicacao:lembretes')->everyMinute()->withoutOverlapping();
Schedule::command('comunicacao:divulgacoes')->everyMinute()->withoutOverlapping();
Schedule::command('comunicacao:avisos-protocolo')->everyMinute()->withoutOverlapping();
