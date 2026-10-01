<?php

namespace App\Jobs;

use App\Models\CollectionRun;
use App\Services\CollectionService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class CollectGoogleMapsJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 900;

    public function __construct(
        public CollectionRun $run,
        public array $options = []
    ) {
        $this->timeout = (int) config('collection.queue.google_maps_timeout', 900);
        $this->tries = (int) config('collection.queue.tries', 2);
    }

    /**
     * Calculate the number of seconds to wait before retrying the job.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return config('collection.queue.backoff', [30, 60]);
    }

    /**
     * Unique identifier for the job.
     */
    public function uniqueId(): string
    {
        return (string) $this->run->id;
    }

    public function handle(CollectionService $service): void
    {
        $service->executeRun($this->run, $this->options);
    }

    /**
     * Handle a job failure.
     */
    public function failed(Throwable $exception): void
    {
        $this->run->update([
            'status' => 'failed',
            'phase' => 'failed',
            'finished_at' => now(),
            'error_message' => $exception->getMessage(),
        ]);
    }
}
