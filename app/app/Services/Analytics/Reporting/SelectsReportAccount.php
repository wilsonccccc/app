<?php

namespace App\Services\Analytics\Reporting;

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Support\Collection;

/**
 * Picks which account the analytics surfaces open on.
 *
 * A single-select page has to answer a question the old multi-select never
 * asked, and answering it badly is worse than the pooling it replaces: landing
 * on a dormant account makes a healthy space look dead.
 *
 * There are two ways to ask, because a request that does not recognise the
 * account it was handed is not equally forgivable everywhere. A screen may
 * quietly land somewhere sensible — the reader can see which account they got,
 * and the picker is right there. A file cannot: it leaves the app and gets
 * forwarded, so `selectAccountOrFail()` exists for the export and refuses
 * rather than substitutes.
 */
trait SelectsReportAccount
{
    /**
     * The requested account, or a 404 when the id does not belong to the space.
     *
     * The export takes this path and the page does not, on purpose. The page
     * can afford to fall back because it names the account it settled on in
     * every prop it renders and offers a picker to change it — a bookmarked
     * multi-select link landing on the space's default account is a mild
     * surprise, immediately visible. A download is the opposite: it is read
     * days later, in a spreadsheet, by someone who was not there when the URL
     * was chosen. A nightly script whose `account_id` was deleted last month
     * would otherwise keep returning 200 with a complete, plausible CSV of a
     * different account, and nothing in the file would say so. The REST report
     * for the same data already 404s on the same input; the two surfaces
     * disagreeing about identical bad input is its own defect.
     *
     * An absent or non-numeric id still resolves leniently: "no account asked
     * for" is not a wrong account, and the export has always had to answer an
     * unfiltered request with something.
     *
     * @param  Collection<int, Account>  $accounts
     */
    protected function selectAccountOrFail(Collection $accounts, mixed $requested): ?Account
    {
        $id = is_scalar($requested) ? (int) $requested : 0;

        if ($id > 0 && $accounts->firstWhere('id', $id) === null) {
            abort(404);
        }

        return $this->selectAccount($accounts, $requested);
    }

    /**
     * The requested account when it belongs to the space, otherwise the one
     * most likely to have something to show: most recently published first,
     * connected accounts ahead of disconnected ones, then alphabetical so the
     * choice is stable for a space that has never published.
     *
     * The lenient path, for the surfaces that show the reader which account
     * they ended up on. Anything producing a file wants selectAccountOrFail().
     *
     * @param  Collection<int, Account>  $accounts
     */
    protected function selectAccount(Collection $accounts, mixed $requested): ?Account
    {
        if ($accounts->isEmpty()) {
            return null;
        }

        $requested = is_scalar($requested) ? (int) $requested : 0;

        if ($requested > 0) {
            $match = $accounts->firstWhere('id', $requested);

            if ($match !== null) {
                return $match;
            }
        }

        $lastPublished = Post::query()
            ->whereIn('account_id', $accounts->pluck('id'))
            ->analyticsEligible()
            ->selectRaw('account_id, MAX(published_at) as last_published_at')
            ->groupBy('account_id')
            ->pluck('last_published_at', 'account_id');

        /** The publish date is compared the other way round to sort it descending. */
        return $accounts
            ->sort(fn (Account $a, Account $b): int => [
                $a->disconnected_at !== null,
                $lastPublished[$b->id] ?? '',
                mb_strtolower($a->display_name),
            ] <=> [
                $b->disconnected_at !== null,
                $lastPublished[$a->id] ?? '',
                mb_strtolower($b->display_name),
            ])
            ->first();
    }

    /**
     * Accounts a space can report on, in picker order.
     *
     * Disconnected accounts stay listed: they still hold everything collected
     * before the token died, and hiding them would make a reconnect prompt
     * unreachable from the page that shows the problem.
     *
     * @return Collection<int, Account>
     */
    protected function reportableAccounts(Space $space): Collection
    {
        return $space->accounts()->orderBy('display_name')->get();
    }
}
