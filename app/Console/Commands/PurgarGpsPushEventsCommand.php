<?php

namespace App\Console\Commands;

use App\Services\GlobalGpsPushService;
use Illuminate\Console\Command;

class PurgarGpsPushEventsCommand extends Command
{
    protected $signature = 'gps:push-purgar-eventos {--dias= : Días de retención a conservar}';

    protected $description = 'Elimina eventos antiguos de gps_push_events según la retención configurada (SDD-036)';

    public function handle(GlobalGpsPushService $pushService): int
    {
        $dias = $this->option('dias') !== null ? (int) $this->option('dias') : null;
        $eliminados = $pushService->purgarEventosAntiguos($dias);

        $this->info("Eventos HTTP Push eliminados: {$eliminados}");

        return self::SUCCESS;
    }
}
