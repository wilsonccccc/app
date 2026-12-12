<?php

namespace App\Console\Commands;

use App\Features\AssistantChat;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

class AssistantFeatureCommand extends Command
{
    protected $signature = 'feature:assistant {email : The user email address} {--off : Turn the assistant off for this user}';

    protected $description = 'Turn the in-app assistant on for a user, or off again';

    public function handle(): int
    {
        $user = User::where('email', Str::lower((string) $this->argument('email')))->first();

        if (! $user) {
            $this->error("User with email [{$this->argument('email')}] not found.");

            return self::FAILURE;
        }

        if ($this->option('off')) {
            Feature::for($user)->deactivate(AssistantChat::class);
            $this->info("Assistant turned off for {$user->email}.");

            if (config('ai.assistant.everyone')) {
                $this->warn('ASSISTANT_FOR_EVERYONE is on, so this user still has the assistant.');
            }

            return self::SUCCESS;
        }

        Feature::for($user)->activate(AssistantChat::class);
        $this->info("Assistant turned on for {$user->email}.");

        return self::SUCCESS;
    }
}
