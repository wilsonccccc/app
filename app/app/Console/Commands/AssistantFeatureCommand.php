<?php

namespace App\Console\Commands;

use App\Features\AssistantChat;
use App\Features\Flags;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class AssistantFeatureCommand extends Command
{
    protected $signature = 'feature:assistant
        {email? : The user email address}
        {--everyone : Turn it on or off for everyone instead of one user}
        {--off : Turn the assistant off}';

    protected $description = 'Turn the in-app assistant on for a user or for everyone, or off again';

    public function handle(): int
    {
        $on = ! $this->option('off');

        if ($this->option('everyone')) {
            Flags::setForEveryone(AssistantChat::class, $on);
            $this->info($on
                ? 'Assistant turned on for everyone.'
                : 'Assistant turned off for everyone. Users it was turned on for by name still have it.');

            return self::SUCCESS;
        }

        if (blank($this->argument('email'))) {
            $this->error('Give a user email address, or pass --everyone.');

            return self::FAILURE;
        }

        $user = User::where('email', Str::lower((string) $this->argument('email')))->first();

        if (! $user) {
            $this->error("User with email [{$this->argument('email')}] not found.");

            return self::FAILURE;
        }

        Flags::setForPerson(AssistantChat::class, $user, $on);
        $this->info($on ? "Assistant turned on for {$user->email}." : "Assistant turned off for {$user->email}.");

        if (! $on && Flags::forEveryone(AssistantChat::class)) {
            $this->warn('The assistant is on for everyone, so this user still has it.');
        }

        return self::SUCCESS;
    }
}
