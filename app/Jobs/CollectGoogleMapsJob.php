<?php

namespace App\Jobs;

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Services\CollectionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CollectGoogleMapsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 240;

    public function __construct(
        public CollectionTarget $target,
        public array $options = []
    ) {}

    public function handle(CollectionService $service): CollectionRun
    {
        return $service->execute($this->target, 'google_maps', $this->options);
    }
}
