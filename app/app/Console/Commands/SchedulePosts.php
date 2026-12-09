<?php

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Post;
use Illuminate\Console\Command;

class SchedulePosts extends Command
{
    protected $signature = 'posts:schedule';

    protected $description = 'Dispatch publishing jobs for due scheduled posts';

    public function handle(): int
    {
        $posts = Post::query()
            ->where('status', PostStatus::Scheduled)
            ->whereNull('parent_id')
            ->where('scheduled_at', '<=', now())
            ->get();

        foreach ($posts as $post) {
            PublishPost::dispatch($post);
        }

        $this->info("Dispatched {$posts->count()} post(s).");

        return self::SUCCESS;
    }
}
