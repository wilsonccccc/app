<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\Plan;
use App\Enums\PostStatus;
use App\Mail\Account\VerifyEmailAddress;
use App\Models\Concerns\HasPrimaryApiToken;
use App\Models\Concerns\NormalizesEmail;
use App\Services\Billing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Billable;
use Laravel\Cashier\Cashier;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use Billable, HasApiTokens, HasFactory, HasPrimaryApiToken, NormalizesEmail, Notifiable;

    /** Days without use, posting or a queue before a user counts as inactive. */
    public const INACTIVE_DAYS = 90;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'onboarded_at',
        'email_verified_at',
    ];

    // Provisioned through trusted server-side tooling, never through mass assignment.
    protected $attributes = [
        'is_admin' => false,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // Internal UI state, not part of the user. `auth.user` is this model
        // serialized whole, so anything left visible here rides every Inertia
        // response; what the front end needs is derived into a prop of its own
        // in HandleInertiaRequests instead.
        'metadata',
        'inactivity_warned_at',
    ];

    protected static function booted(): void
    {
        /**
         * Mirrors the signup subscribe below. Only the email travels, since the
         * row is gone by the time the job runs; the job payload is encrypted.
         * DeleteUser's bulk path deletes by query, so it queues these itself.
         */
        static::deleted(function (User $user) {
            if (config('services.resend.segment_id')) {
                DB::afterCommit(fn () => \App\Jobs\RemoveFromMailingList::dispatch($user->email));
            }
        });

        static::created(function (User $user) {
            /**
             * The API key exists from the first moment the account does, so
             * every read of it is a read: nothing has to mint one as a side
             * effect of rendering a page. Uses the relation query rather than
             * an accessor so nothing warms a stale copy on the new model.
             */
            $user->ensurePrimaryApiToken();

            // Capture the invitation before the signup transaction consumes it.
            $invitation = OrganizationInvitation::query()
                ->pending()
                ->where('email', $user->email)
                ->with(['organization:id,name', 'inviter:id,name,email'])
                ->first();

            // Queue external work only after the account and workspace are committed.
            if (config('services.resend.segment_id')) {
                DB::afterCommit(fn () => \App\Jobs\SubscribeToMailingList::dispatch($user, invited: $invitation !== null));
            }

            $adminEmails = config('mail.admin_emails', []);

            if (empty($adminEmails)) {
                return;
            }

            $method = $user->google_id ? 'google' : 'email';

            $notification = new \App\Mail\Internal\NewUserSignup(
                $user,
                $method,
                invitedToOrganization: $invitation?->organization?->name,
                invitedBy: $invitation !== null
                    ? ($invitation->inviter?->name ?: $invitation->inviter?->email)
                    : null,
            );

            DB::afterCommit(fn () => Mail::to($adminEmails)->send($notification));
        });
    }

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }

    /**
     * The user's organization, creating it on first use. Members who only joined
     * other users' spaces own none until they create a space of their own.
     */
    public function currentOrganization(): Organization
    {
        return $this->organizations()->firstOrCreate([], ['name' => Organization::DEFAULT_NAME]);
    }

    public function roleFor(Organization $organization): ?OrganizationRole
    {
        return $organization->roleFor($this);
    }

    public function hasRoleFor(Organization $organization, OrganizationRole $role): bool
    {
        return $this->roleFor($organization) === $role;
    }

    public function isOwnerFor(Organization $organization): bool
    {
        return $this->hasRoleFor($organization, OrganizationRole::Owner);
    }

    public function isCreatorFor(Organization $organization): bool
    {
        return $this->hasRoleFor($organization, OrganizationRole::Creator);
    }

    public function isPublisherFor(Organization $organization): bool
    {
        return $this->hasRoleFor($organization, OrganizationRole::Publisher);
    }

    public function isApproverFor(Organization $organization): bool
    {
        return $this->hasRoleFor($organization, OrganizationRole::Approver);
    }

    public function isManagerFor(Organization $organization): bool
    {
        return $this->hasRoleFor($organization, OrganizationRole::Manager);
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(Space::class);
    }

    /**
     * Spaces reached through a membership: every space of every organization
     * the user belongs to, including ones added after they joined.
     */
    public function memberSpaces(): BelongsToMany
    {
        return $this->belongsToMany(
            Space::class,
            'organization_members',
            'user_id',
            'organization_id',
            'id',
            'organization_id'
        )
            ->using(OrganizationMember::class)
            ->withPivot('joined_at', 'free_plan_grandfathered_at', 'quota_suspended_at')
            ->wherePivotNull('quota_suspended_at')
            ->withTimestamps();
    }

    /**
     * Every space this user can reach, off the one definition the policies use.
     *
     * @return Builder<Space>
     *
     * @see Space::scopeAccessibleBy
     */
    public function accessibleSpaces(): Builder
    {
        return Space::query()->accessibleBy($this);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function accounts(): HasManyThrough
    {
        return $this->hasManyThrough(Account::class, Space::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function hasGiftedPlan(): bool
    {
        return (bool) $this->is_gifted;
    }

    /**
     * Whether no plan limit applies to this user: a gift, or an install that
     * does not bill at all (see Billing), where everyone is uncapped.
     */
    public function hasUnlimitedPlan(): bool
    {
        return $this->hasGiftedPlan() || ! Billing::enabled();
    }

    public function onPaidPlan(): bool
    {
        return $this->subscribed('default');
    }

    /**
     * The plan filter keys the backoffice listings accept: every Plan plus
     * `gifted`, which is a flag beside the plan rather than one of them.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public static function planFilterOptions(): array
    {
        return [
            ...array_map(fn (array $plan) => ['key' => $plan['key'], 'label' => $plan['label']], Plan::catalog()),
            ['key' => Plan::None->value, 'label' => Plan::None->label()],
            ['key' => 'gifted', 'label' => 'Gifted'],
        ];
    }

    /**
     * Users on the given plan filter key (see planFilterOptions()), read the way
     * AccountQuota::currentPlan() reads it: the latest `default` subscription
     * while valid, else the legacy Free stamp. Gifted users match only `gifted`.
     */
    public function scopeOnPlan(Builder $query, string $plan): void
    {
        $query->where('is_gifted', $plan === 'gifted');

        if ($plan === 'gifted') {
            return;
        }

        $unpaid = in_array($plan, [Plan::Free->value, Plan::None->value], true);

        $prices = $unpaid
            ? array_values(array_filter(array_map(fn (Plan $plan) => $plan->priceId(), Plan::cases())))
            : array_filter([Plan::from($plan)->priceId()]);

        $paidSubscription = fn (Builder $subscription) => $subscription
            ->where('id', Cashier::$subscriptionModel::query()
                ->select('id')
                ->whereColumn('user_id', 'users.id')
                ->where('type', 'default')
                ->latest()
                ->limit(1))
            ->whereIn('stripe_price', $prices)
            ->where(fn (Builder $valid) => $valid->active()
                ->orWhere(fn (Builder $trial) => $trial->onTrial())
                ->orWhere(fn (Builder $grace) => $grace->onGracePeriod()));

        if ($unpaid) {
            $query->whereDoesntHave('subscriptions', $paidSubscription)
                ->when(
                    $plan === Plan::Free->value,
                    fn (Builder $query) => $query->whereNotNull('legacy_free_plan_at'),
                    fn (Builder $query) => $query->whereNull('legacy_free_plan_at'),
                );
        } else {
            $query->whereHas('subscriptions', $paidSubscription);
        }
    }

    /**
     * Users by how they sit in organizations. `owner` owns an organization
     * with at least one member; `member` belongs to another user's
     * organization (a user can be both); `solo` is neither. Suspended members
     * still count: the membership exists, only its quota is paused.
     */
    public function scopeWithOrganizationRole(Builder $query, string $role): void
    {
        $ownsTeam = fn ($sub) => $sub->selectRaw('1')
            ->from('organizations')
            ->join('organization_members', 'organization_members.organization_id', '=', 'organizations.id')
            ->whereColumn('organizations.user_id', 'users.id');

        $isMember = fn ($sub) => $sub->selectRaw('1')
            ->from('organization_members')
            ->whereColumn('organization_members.user_id', 'users.id');

        match ($role) {
            'owner' => $query->whereExists($ownsTeam),
            'member' => $query->whereExists($isMember),
            'solo' => $query->whereNotExists($ownsTeam)->whereNotExists($isMember),
        };
    }

    /**
     * Solo users eligible for pruning: for INACTIVE_DAYS they have not used
     * the app (no authenticated request) or authored a post (imports don't
     * count), and nothing sits in their queue. Never matches admins, gifted
     * accounts, organization owners or members (deleting a member cascades
     * their posts out of someone else's organization), or anyone with a
     * subscription Stripe may still bill (trial, grace, past due).
     */
    public function scopeInactive(Builder $query): void
    {
        $cutoff = now()->subDays(self::INACTIVE_DAYS);

        $query->where('is_admin', false)
            ->where('is_gifted', false)
            ->where('created_at', '<', $cutoff)
            ->where(fn (Builder $activity) => $activity
                ->whereNull('last_activity_at')
                ->orWhere('last_activity_at', '<', $cutoff))
            ->withOrganizationRole('solo')
            ->whereDoesntHave('subscriptions', fn (Builder $subscription) => $subscription
                ->where('stripe_status', '!=', 'incomplete_expired')
                ->where(fn (Builder $live) => $live
                    ->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now())))
            ->whereDoesntHave('posts', fn (Builder $post) => $post->whereIn('status', [
                PostStatus::Scheduled,
                PostStatus::Processing,
                PostStatus::PendingApproval,
            ]))
            ->whereDoesntHave('posts', fn (Builder $post) => $post
                ->where('created_at', '>=', $cutoff)
                ->whereNull('metadata->imported_at'));
    }

    /**
     * Whether this account still holds the retired Free plan. Stamped once on
     * every account that had no subscription when Free was withdrawn, and
     * cleared for good the first time a subscription goes live, so cancelling
     * later ends access instead of returning to Free.
     */
    public function hasLegacyFreePlan(): bool
    {
        return $this->legacy_free_plan_at !== null;
    }

    /**
     * forceFill because the column is kept out of $fillable, like
     * trial_started_at: only the billing lifecycle writes it.
     */
    public function forfeitLegacyFreePlan(): void
    {
        if (! $this->hasLegacyFreePlan()) {
            return;
        }

        $this->forceFill(['legacy_free_plan_at' => null])->save();
    }

    /**
     * Whether this account has ever started a trial. FreeTrial writes the stamp
     * before it asks Stripe for the trial (the subscription webhooks latch it
     * too, for the retired checkout trial), and nothing ever clears it, so a
     * customer who trials, churns and comes back later is charged from day one
     * instead of being handed a second free week.
     */
    public function hasUsedTrial(): bool
    {
        return $this->trial_started_at !== null;
    }

    /**
     * Whether the product tour still owes this user a run. Anyone can replay
     * it from the user menu; this is only the one unprompted showing.
     */
    public function needsProductTour(): bool
    {
        return $this->onboarded_at !== null && ($this->metadata['tour_seen_at'] ?? null) === null;
    }

    /**
     * Stamp the tour as seen. Idempotent: a second close (two tabs, a double
     * click) keeps the first stamp rather than moving it.
     */
    public function markProductTourSeen(): void
    {
        if (! $this->needsProductTour()) {
            return;
        }

        $this->metadata = array_merge($this->metadata ?? [], [
            'tour_seen_at' => now()->toISOString(),
        ]);

        $this->save();
    }

    /** Owe the tour again, as on the day they signed up. A dev tool, not a product path. */
    public function resetProductTour(): void
    {
        $this->metadata = Arr::except($this->metadata ?? [], 'tour_seen_at');

        $this->save();
    }

    /**
     * Laravel's hook for the verification mail, pointed at our own Mailable so
     * it carries the app's mail layout like every other message we send.
     */
    public function sendEmailVerificationNotification(): void
    {
        Mail::to($this)->send(new VerifyEmailAddress($this));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'inactivity_warned_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_gifted' => 'boolean',
            'metadata' => 'array',
            'connect_nudge_sent_at' => 'datetime',
            'first_post_nudge_sent_at' => 'datetime',
            'trial_started_at' => 'datetime',
            'legacy_free_plan_at' => 'datetime',
        ];
    }
}
