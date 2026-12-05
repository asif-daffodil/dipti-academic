<?php

namespace App\Jobs;

use App\Domain\Results\GenerateSemesterResultsAction;
use App\Models\ResultRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateSemesterResultsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $resultRunId,
    ) {}

    public function uniqueId(): string
    {
        return 'result-run-'.$this->resultRunId;
    }

    public function handle(GenerateSemesterResultsAction $action): void
    {
        $run = ResultRun::query()->find($this->resultRunId);
        if (! $run instanceof ResultRun) {
            return;
        }

        $action->execute($run);
    }
}
