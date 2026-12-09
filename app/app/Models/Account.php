<?php

namespace App\Models;

use App\Enums\ResendEvent;
use App\Jobs\SendResendEvent;
use App\Mail\Alerts\AccountDisconnected as AccountDisconnectedMail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class Account extends Model
{
    /** @use HasFactory<\Database\Factories\AccountFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updated(function (Account $account) {
            $account->notifyOwnerOnDisconnect();
        });

        static::created(function (Account $account) {
            $account->reportFirstConnection();
        });
    }

    /**
     * Tell Resend the owner has connected an account, but only for their first
     * one ever. The automation waiting on it asks whether they ever got past an
     * empty workspace, so later connections are events Resend would discard.
     *
     * The space is fetched through the relation query rather than the `space`
     * accessor so the freshly created model is handed back with no relations
     * warmed: the caller that connects an account and then edits its space
     * would otherwise read this hook's stale copy.
     */
    private function reportFirstConnection(): void
    {
        $owner = $this->space()->first()?->user;

        if ($owner === null || $owner->accounts()->count() > 1) {
            return;
        }

        SendResendEvent::dispatch($owner, ResendEvent::AccountConnected);
    }

    /**
     * Email the space owner the first time an account flips into a disconnected
     * state (token revoked out-of-band, refresh failed). Only the null -> set
     * transition notifies, so reconnects and repeated failures stay quiet.
     *
     * Manual disconnects delete the row rather than set the flag, and the
     * import-reconciliation bulk update writes via the query builder, which
     * bypasses model events by design — neither reaches this path.
     */
    private function notifyOwnerOnDisconnect(): void
    {
        if ($this->disconnected_at === null || $this->getOriginal('disconnected_at') !== null) {
            return;
        }

        $owner = $this->space?->user;

        if ($owner !== null) {
            Mail::to($owner)->send(new AccountDisconnectedMail($this));
        }
    }

    protected $fillable = [
        'sid',
        'social',
        'display_name',
        'handler',
        'avatar',
        'session',
        'is_active',
        'disconnected_at',
        'client_connected_at',
        'analytics_metric_health',
        'analytics_fetched_at',
        'analytics_account_fetched_at',
        'scope_state',
    ];

    protected $hidden = [
        'session',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'session' => 'encrypted',
            'disconnected_at' => 'datetime',
            // Set only when enforcement switches an account off, never when the
            // owner does — see App\Services\AccountParker. Deliberately absent
            // from $fillable: privileged code writes it, like is_gifted.
            'quota_parked_at' => 'datetime',
            'client_connected_at' => 'datetime',
            'analytics_metric_health' => 'array',
            'analytics_fetched_at' => 'datetime',
            'analytics_account_fetched_at' => 'datetime',
            'scope_state' => 'array',
        ];
    }

    /** @return Attribute<string|null, never> */
    protected function avatar(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Storage::disk('s3')->url($value) : null,
        );
    }

    /**
     * The public URL of this account's profile or page on its platform, or
     * null when the platform hands us nothing that resolves to one.
     *
     * Most platforms return a real username, which slots straight into their
     * profile URL. Facebook and LinkedIn do not — their APIs give a display
     * name, so `handler` holds something like "Acme Studio" and the
     * platform id in `sid` is the only addressable handle.
     *
     * @return Attribute<string|null, never>
     */
    protected function profileUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => match ($this->social) {
            'facebook' => $this->sid ? "https://www.facebook.com/{$this->sid}" : null,
            'linkedin' => $this->linkedinCompanyUrl(),
            default => $this->handleProfileUrl(),
        });
    }

    /**
     * LinkedIn organization pages are reachable by their numeric id. Personal
     * profiles are not — the member id in the URN is not the vanity slug the
     * public URL needs — so those resolve to null.
     */
    private function linkedinCompanyUrl(): ?string
    {
        $sid = (string) $this->sid;
        $prefix = 'urn:li:organization:';

        if (! str_starts_with($sid, $prefix)) {
            return null;
        }

        $id = substr($sid, strlen($prefix));

        return ctype_digit($id) ? "https://www.linkedin.com/company/{$id}/" : null;
    }

    /**
     * Build the profile URL from the stored username. TikTok falls back to a
     * display name when it withholds the username, so anything that isn't a
     * plausible handle is rejected rather than baked into a broken link.
     */
    private function handleProfileUrl(): ?string
    {
        $handle = ltrim(trim((string) $this->handler), '@');

        if ($handle === '' || preg_match('/[^A-Za-z0-9._-]/', $handle) === 1) {
            return null;
        }

        return match ($this->social) {
            'threads' => "https://www.threads.net/@{$handle}",
            'instagram' => "https://www.instagram.com/{$handle}/",
            'tiktok' => "https://www.tiktok.com/@{$handle}",
            'pinterest' => "https://www.pinterest.com/{$handle}/",
            /**
             * A channel that never claimed a handle has no customUrl, so
             * YouTubeDriver::getUserProfile stores the channel id under both
             * `sid` and `handler` — which is the one reliable way to tell the
             * two apart here. Judging by shape instead sent a real 24-character
             * handle beginning "UC" to a /channel/ URL that 404s.
             */
            'youtube' => $handle === (string) $this->sid
                ? "https://www.youtube.com/channel/{$handle}"
                : "https://www.youtube.com/@{$handle}",
            'x' => "https://x.com/{$handle}",
            default => null,
        };
    }

    /**
     * Determine whether the given social account is actively connected to a
     * space other than the one provided. A social account may only be
     * connected to a single space at a time.
     */
    public static function isConnectedElsewhere(string $sid, string $social, int $exceptSpaceId): bool
    {
        return static::query()
            ->where('sid', $sid)
            ->where('social', $social)
            ->where('space_id', '!=', $exceptSpaceId)
            ->whereNull('disconnected_at')
            ->exists();
    }

    /**
     * Filter the given social account ids down to those already actively
     * connected to a space other than the one provided.
     *
     * @param  array<int, string>  $sids
     * @return array<int, string>
     */
    public static function sidsConnectedElsewhere(array $sids, string $social, int $exceptSpaceId): array
    {
        if ($sids === []) {
            return [];
        }

        return static::query()
            ->whereIn('sid', $sids)
            ->where('social', $social)
            ->where('space_id', '!=', $exceptSpaceId)
            ->whereNull('disconnected_at')
            ->pluck('sid')
            ->all();
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function inboxComments(): HasMany
    {
        return $this->hasMany(InboxComment::class);
    }

    /** @return MorphMany<MetricSnapshot, $this> */
    public function snapshots(): MorphMany
    {
        return $this->morphMany(MetricSnapshot::class, 'subject');
    }
}
