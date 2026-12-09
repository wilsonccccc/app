<?php

namespace App\Models;

use App\Enums\SpacePermission;
use App\Services\AccountQuota;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A public link that lets an agency's client connect their own social
 * accounts into a space without a Zilfu login — and without handing anybody
 * their password: the client signs in on the platform's own consent screen
 * and Zilfu receives only the token.
 *
 * A link connects anything its creator could connect themselves, and
 * re-sharing an account the space already holds refreshes it, so the same
 * link also repairs a client's expired login. Minting revokes the previous
 * live link, so each space has at most one out at a time.
 *
 * Lookups go through the token's hash. The raw token is also kept, encrypted
 * with the app key, so the agency can copy the link again from the accounts
 * panel while it is live — it is never returned anywhere else.
 */
class ConnectLink extends Model
{
    use MassPrunable;

    public const TOKEN_LENGTH = 48;

    public const EXPIRES_IN_HOURS = 48;

    protected $fillable = [
        'space_id',
        'created_by',
        'token_hash',
        'token',
        'expires_at',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected $hidden = [
        'token',
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Mint a link and revoke whichever live one it replaces.
     *
     * @return array{0: self, 1: string} the link and its raw token
     */
    public static function mint(Space $space, User $creator): array
    {
        $raw = Str::random(self::TOKEN_LENGTH);

        /**
         * Serialized on the space row: two mints at once (two members, or a
         * double click) would otherwise both revoke before either inserts and
         * leave two live links, only one of which the panel can show.
         */
        $link = DB::transaction(function () use ($space, $creator, $raw): self {
            Space::query()->whereKey($space->id)->lockForUpdate()->first();

            static::query()
                ->where('space_id', $space->id)
                ->live()
                ->update(['revoked_at' => now()]);

            return static::create([
                'space_id' => $space->id,
                'created_by' => $creator->id,
                'token_hash' => self::hashToken($raw),
                'token' => $raw,
                'expires_at' => now()->addHours(self::EXPIRES_IN_HOURS),
            ]);
        });

        return [$link, $raw];
    }

    public static function hashToken(string $raw): string
    {
        return hash('sha256', $raw);
    }

    public static function findByRawToken(string $raw): ?self
    {
        return static::query()->where('token_hash', self::hashToken($raw))->first();
    }

    /**
     * @param  Builder<ConnectLink>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isLive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * Whether the link still opens anything: live, on a paid plan, and still
     * vouched for by a member who may manage the space's accounts — a link
     * minted by someone who has since been removed dies with their access.
     */
    public function isUsable(): bool
    {
        if (! $this->isLive() || ! $this->space || ! $this->creator) {
            return false;
        }

        return app(AccountQuota::class)->allowsConnectLinks($this->space->user)
            && $this->space->hasPermission($this->creator, SpacePermission::ManageAccounts);
    }

    /** Also where the OAuth callback sends the client back to: no session needed. */
    public function url(): string
    {
        return route('connect.show', $this->token);
    }

    public function revoke(): void
    {
        $this->update(['revoked_at' => now()]);
    }

    /**
     * @return Builder<ConnectLink>
     */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now()->subDays(30));
    }
}
