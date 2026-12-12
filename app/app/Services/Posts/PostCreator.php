<?php

namespace App\Services\Posts;

use App\Enums\PostCreatedWith;
use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Enums\WebhookEvent;
use App\Jobs\PublishPost;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\Space;
use App\Models\User;
use App\Services\Media\MediaResolver;
use App\Services\PostQuota;
use App\Services\Publishing\PublishManager;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PostCreator
{
    public function __construct(
        private WebhookDispatcher $webhooks,
        private MediaResolver $resolver,
        private PostQuota $quota,
        private PublishManager $publish,
    ) {}

    /**
     * Create one or more posts as a cluster.
     *
     * @param  array{at?: int|null, is_draft?: bool, items: array<int, array<string, mixed>>}  $validated
     * @return array<int, Post>
     */
    public function create(array $validated, User $user, PostCreatedWith $createdWith): array
    {
        $isDraft = $validated['is_draft'] ?? false;
        $scheduledAt = isset($validated['at']) ? Carbon::createFromTimestampMs($validated['at']) : null;
        $publishNow = ! $isDraft && $scheduledAt === null;
        $cluster_id = Str::ulid();
        $userId = $user->id;

        if ($publishNow) {
            $scheduledAt = now();
        }

        $space = Space::find($validated['space_id']);
        $resolved = $this->resolver->resolveItems($validated['items'], $user, $space);

        $posts = DB::transaction(function () use ($validated, $isDraft, $scheduledAt, $cluster_id, $userId, $resolved, $space, $createdWith) {
            if (! $isDraft) {
                $owner = Space::findOrFail($validated['space_id'])->user;

                User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

                // One post per targeted account, checked up front: the whole
                // submission has to fit or none of it is created.
                $needed = count($validated['items']);

                if (! $this->quota->canCreatePosts($owner, $needed)) {
                    abort(422, $this->quota->limitMessage($owner, $needed));
                }
            }

            $posts = [];
            $status = $isDraft ? PostStatus::Draft : PostStatus::Scheduled;

            foreach ($validated['items'] as $itemIndex => $item) {
                $metadata = array_filter($item['metadata'] ?? [], fn ($v) => $v !== null && $v !== '');

                $parentPost = Post::create([
                    /** Absent only on YouTube, where the description is optional; see CreatePostsRules. */
                    'content' => $item['main']['content'] ?? '',
                    'status' => $status,
                    'scheduled_at' => $isDraft ? null : $scheduledAt,
                    'metadata' => $metadata ?: null,
                    'created_with' => $createdWith,
                    'cluster_id' => $cluster_id,
                    'user_id' => $userId,
                    'account_id' => $item['account_id'],
                ]);

                $this->attachMedia($parentPost, $resolved[$itemIndex]['main']);

                foreach ($item['children'] ?? [] as $index => $child) {
                    $childPost = Post::create([
                        'content' => $child['content'],
                        'status' => $status,
                        'order' => $index + 1,
                        'scheduled_at' => $isDraft ? null : $scheduledAt,
                        'created_with' => $createdWith,
                        'cluster_id' => $cluster_id,
                        'parent_id' => $parentPost->id,
                        'user_id' => $userId,
                        'account_id' => $item['account_id'],
                    ]);

                    $this->attachMedia($childPost, $resolved[$itemIndex]['children'][$index] ?? []);
                }

                $commentAccount = empty($validated['comment'])
                    ? null
                    : $space->accounts->firstWhere('id', (int) $item['account_id']);

                if ($commentAccount !== null && $this->publish->supportsReply($commentAccount->social)) {
                    ScheduledComment::create([
                        'content' => $validated['comment']['content'],
                        'delay_minutes' => $validated['comment']['delay_minutes'],
                        'status' => ScheduledCommentStatus::Pending,
                        'post_id' => $parentPost->id,
                        'account_id' => $item['account_id'],
                        'user_id' => $userId,
                    ]);
                }

                $posts[] = $parentPost;
            }

            return $posts;
        });

        if ($publishNow) {
            foreach ($posts as $post) {
                PublishPost::dispatch($post);
            }
        }

        if (! $isDraft && ! $publishNow) {
            foreach ($posts as $post) {
                $this->webhooks->dispatch(WebhookEvent::PostScheduled, $post->account->space, [
                    'post_id' => $post->id,
                    'cluster_id' => $cluster_id,
                    'account_id' => $post->account_id,
                    'scheduled_at' => $scheduledAt->toIso8601String(),
                ]);
            }
        }

        return $posts;
    }

    /**
     * @param  array<int, \App\Models\Media>  $rows
     */
    private function attachMedia(Post $post, array $rows): void
    {
        foreach ($rows as $media) {
            if ($media->post_id !== null || $media->space_id !== null) {
                $replica = $media->replicate(['id']);
                $replica->post_id = $post->id;
                $replica->space_id = null;
                $replica->save();
            } else {
                $media->update(['post_id' => $post->id]);
            }
        }
    }
}
