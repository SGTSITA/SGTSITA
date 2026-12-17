<?php

namespace App\Jobs;

use App\Services\GlobalGpsPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessGlobalGpsPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly string $dataType,
        public readonly array $records,
        public readonly string $sourceIp = ''
    ) {
    }

    public function handle(GlobalGpsPushService $pushService): void
    {
        $pushService->procesarLotePush($this->dataType, $this->records, $this->sourceIp);
    }
}
