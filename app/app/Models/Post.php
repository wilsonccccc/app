<?php

namespace App\Models;

use App\Enums\PostCreatedWith;
use App\Enums\PostStatus;
use App\Enums\ResendEvent;
use App\Jobs\SendResendEvent;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Post extends Model
{
    /** @use HasFactory<\Database\Factories\PostFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::created(function (Post $post) {
            $post->reportFirstPost();
        });
    }

    /**
     * Tell Resend the author has a post, but only for their first one ever. Any
     * post counts, draft included, matching the activation gate this replaces —
     * so an analytics import that writes rows through Eloquent also closes it.
     *
     * The author is fetched through the relation query rather than the `user`
     * accessor so the freshly created model is handed back with no relations
     * warmed: a caller that updates the author afterwards would otherwise read
     * this hook's stale copy.
     */
    private function reportFirstPost(): void
    {
        $author = $this->user()->first();

        if ($author === null || $author->posts()->count() > 1) {
            return;
        }

        SendResendEvent::dispatch($author, ResendEvent::PostCreated);
    }

    protected $fillable = [
        'created_with',
        'content',
        'status',
        'order',
        'scheduled_at',
        'published_at',
        'platform_unavailable_at',
        'comments_synced_at',
        'metadata',
        'analytics',
        'cluster_id',
        'parent_id',
        'user_id',
        'account_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_with' => PostCreatedWith::class,
            'status' => PostStatus::class,
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'platform_unavailable_at' => 'datetime',
            'comments_synced_at' => 'datetime',
            'metadata' => 'array',
            'analytics' => 'array',
        ];
    }

    /**
     * Published posts that carry usable analytics.
     *
     * Several drivers write an empty array when a platform answers with no
     * data, which passes a NOT NULL check but is not a measurement: counted as
     * a real zero it drags averages down and inflates the post count behind
     * every figure. The comparison is cast to text rather than using a JSON
     * operator because the column is `json`, which PostgreSQL gives no
     * equality operator at all, and because the test suite runs on SQLite.
     *
     * A stored `{"views": 0}` is a genuine measurement and stays in.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Post>  $query
     */
    public function scopeAnalyticsEligible(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('status', PostStatus::Published)
            ->whereNotNull('published_at')
            ->whereNotNull('analytics')
            ->whereRaw("CAST(analytics AS TEXT) <> '[]'");
    }

    /**
     * Published inside a reporting window.
     *
     * The bounds arrive carrying the organization timezone, which is the right
     * instant but the wrong string: Laravel binds a DateTimeInterface with
     * `format('Y-m-d H:i:s')` and never converts it, so an Auckland midnight
     * would reach the database as `00:00:00` and be compared against
     * UTC-stored timestamps — sliding the whole window by the zone's offset
     * and dropping a post the KPI cards above the chart still counted.
     * Converting to UTC here is not optional, which is why every analytics
     * range query goes through this scope rather than writing its own
     * whereBetween.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Post>  $query
     */
    public function scopePublishedBetween(\Illuminate\Database\Eloquent\Builder $query, Carbon $from, Carbon $to): void
    {
        $query->whereBetween('published_at', [$from->copy()->utc(), $to->copy()->utc()]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Post::class, 'parent_id')->orderBy('order');
    }

    public function scheduledComments(): HasMany
    {
        return $this->hasMany(ScheduledComment::class);
    }

    public function inboxComments(): HasMany
    {
        return $this->hasMany(InboxComment::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class)->orderBy('order');
    }

    public function review(): HasOne
    {
        return $this->hasOne(PostReview::class);
    }

    /** @return MorphMany<MetricSnapshot, $this> */
    public function snapshots(): MorphMany
    {
        return $this->morphMany(MetricSnapshot::class, 'subject');
    }
}
