<?php

namespace App\Models;

use App\Enums\ReportRangeMode;
use App\Services\Analytics\AnalyticsRange;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A client-facing analytics report reachable by an unguessable link.
 *
 * The link is the product: an agency sends one URL per client and the client
 * opens it without an account, a login, or a seat. What it renders is the same
 * report the app serves — the same numbers under the same health gate — so a
 * figure a client quotes back can always be reconciled with the page it came
 * from.
 */
class SharedReport extends Model
{
    /** @use HasFactory<\Database\Factories\SharedReportFactory> */
    use HasFactory;

    /**
     * Long enough that guessing is hopeless, short enough to paste in an email.
     *
     * 26 base32 characters carry ~130 bits. The link is the only credential a
     * report has, so it is generated from the CSPRNG rather than from anything
     * derivable — a sequential id or a hash of the space would let one client's
     * link predict another's.
     */
    private const TOKEN_LENGTH = 26;

    protected $fillable = [
        'space_id',
        'token',
        'title',
        'account_ids',
        'range_mode',
        'rolling_days',
        'starts_on',
        'ends_on',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'account_ids' => 'array',
            'range_mode' => ReportRangeMode::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $report): void {
            $report->token ??= self::freshToken();
        });
    }

    public static function freshToken(): string
    {
        return Str::lower(Str::random(self::TOKEN_LENGTH));
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /**
     * The dates this report covers, resolved in the organization's timezone.
     *
     * A rolling report is recomputed on every view, which is the whole point of
     * the mode: the client bookmarks one link and it is current every month. A
     * fixed one is parsed through the same {@see AnalyticsRange} the page and
     * the API use, so a report cannot cover a range those would refuse — an end
     * date past the space's today included.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function range(): array
    {
        $timezone = $this->space->timezone ?? 'UTC';

        if ($this->range_mode === ReportRangeMode::Rolling) {
            $days = max(1, (int) ($this->rolling_days ?? 30));
            $end = now($timezone)->startOfDay();

            return AnalyticsRange::parse(
                $end->copy()->subDays($days - 1)->toDateString(),
                $end->toDateString(),
                $timezone,
            );
        }

        return AnalyticsRange::parse(
            $this->starts_on?->toDateString(),
            $this->ends_on?->toDateString(),
            $timezone,
        );
    }

    /**
     * The accounts this report covers, in the order the space lists them.
     *
     * `account_ids` is a filter, never a source: the accounts are read from the
     * space and then narrowed. An account moved, deleted, or disconnected since
     * the link was written simply drops out, rather than being resurrected from
     * a stale id — and an id that was never in this space cannot be smuggled in
     * by editing the row.
     *
     * @param  Collection<int, Account>  $reportable
     * @return Collection<int, Account>
     */
    public function selectAccounts(Collection $reportable): Collection
    {
        $ids = $this->account_ids;

        if ($ids === null || $ids === []) {
            return $reportable->values();
        }

        return $reportable->filter(fn (Account $account): bool => in_array($account->id, $ids, true))->values();
    }

    public function url(): string
    {
        return route('reports.public', $this->token);
    }

    /**
     * Counted with a bare update rather than a save so opening a report never
     * touches `updated_at` — the agency's list orders by when the report was
     * last edited, and a client refreshing the page is not an edit.
     */
    public function recordView(): void
    {
        $this->newQuery()
            ->whereKey($this->getKey())
            ->update(['view_count' => $this->view_count + 1]);
    }
}
