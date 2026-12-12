<?php

namespace App\Console\Commands;

use App\Actions\ImportPost;
use App\Exceptions\OAuthRefreshException;
use App\Models\Account;
use App\Services\Import\ImportManager;
use App\Services\OAuth\OAuthManager;
use Illuminate\Console\Command;

class ImportPostCommand extends Command
{
    protected $signature = 'posts:import {account : The account ID} {platformId : The platform post ID} {--download : Download media to storage instead of reusing the remote URL}';

    protected $description = 'Import a single existing post from a connected social account';

    public function handle(ImportManager $imports, OAuthManager $oauth, ImportPost $action): int
    {
        $account = Account::find($this->argument('account'));

        if (! $account) {
            $this->error("Account [{$this->argument('account')}] not found.");

            return self::FAILURE;
        }

        if ($account->disconnected_at || ! in_array($account->social, $imports->supported(), true)) {
            $this->error("Account [{$account->id}] is not a connected, importable account.");

            return self::FAILURE;
        }

        try {
            $oauth->ensureFreshToken($account);
        } catch (OAuthRefreshException $e) {
            $this->error("Could not refresh access token: {$e->getMessage()}");

            return self::FAILURE;
        }

        $post = $imports->driver($account->social)->fetch($account, $this->argument('platformId'));

        if (! $post) {
            $this->warn("Skipped: post [{$this->argument('platformId')}] is a reply, repost, or otherwise excluded.");

            return self::SUCCESS;
        }

        $model = $action($account, $post, (bool) $this->option('download'));

        $this->info("Imported post #{$model->id} from {$account->social} ({$this->argument('platformId')}).");

        return self::SUCCESS;
    }
}
