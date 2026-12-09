<?php

namespace App\Console\Commands;

use App\Services\PlatformStatus;
use Illuminate\Console\Command;

class PollPlatformStatus extends Command
{
    protected $signature = 'platforms:poll-status';

    protected $description = 'Poll social platform status pages for publishing incidents';

    public function handle(PlatformStatus $status): int
    {
        $result = $status->poll();

        $this->info("Updated {$result['updated']} platform status source(s).");

        if ($result['failed'] > 0) {
            $this->warn("Could not update {$result['failed']} platform status source(s); fresh cached answers were kept.");
        }

        return self::SUCCESS;
    }
}
