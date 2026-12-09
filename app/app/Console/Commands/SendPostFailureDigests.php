<?php

namespace App\Console\Commands;

use App\Jobs\SendPostFailureDigest;
use App\Models\PendingPostFailure;
use App\Models\User;
use Illuminate\Console\Command;

class SendPostFailureDigests extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'posts:send-failure-digests';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Queue one failure digest per user with pending post failures';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        User::query()->whereIn('id', PendingPostFailure::query()->select('user_id'))
            ->select('id')->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    SendPostFailureDigest::dispatch($user->id);
                }
            });

        return self::SUCCESS;
    }
}
