<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\SpacePermission;
use App\Models\Concerns\NormalizesEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An open seat in an organization. Accepting it grants access to every space
 * the organization holds, so there is one invitation per person rather than one
 * per person per space.
 */
class OrganizationInvitation extends Model
{
    /** @use HasFactory<\Database\Factories\OrganizationInvitationFactory> */
    use HasFactory, NormalizesEmail;

    public const TOKEN_LENGTH = 48;

    public const EXPIRES_IN_DAYS = 7;

    protected $fillable = [
        'organization_id',
        'invited_by_user_id',
        'email',
        'permissions',
        'token',
        'expires_at',
        'accepted_at',
    ];

    /**
     * Raw (un-hashed) token, populated only during creation/resend so the
     * Mailable can build a URL. Never persisted.
     */
    public ?string $raw_token = null;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'permissions' => AsEnumCollection::of(SpacePermission::class),
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    public function role(): ?OrganizationRole
    {
        return OrganizationRole::fromPermissions($this->permissions ?? []);
    }

    /**
     * @param  Builder<OrganizationInvitation>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /**
     * @param  Builder<OrganizationInvitation>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '<=', now());
    }

    public function isExpired(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isPast();
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isPending(): bool
    {
        return ! $this->isAccepted() && ! $this->isExpired();
    }

    public static function generateRawToken(): string
    {
        return Str::random(self::TOKEN_LENGTH);
    }

    public static function hashToken(string $raw): string
    {
        return hash('sha256', $raw);
    }

    public static function findByRawToken(string $raw): ?self
    {
        return static::query()->where('token', self::hashToken($raw))->first();
    }

    public static function defaultExpiry(): Carbon
    {
        return now()->addDays(self::EXPIRES_IN_DAYS);
    }
}
