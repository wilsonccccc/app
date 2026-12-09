<?php

namespace App\Services\Analytics;

use Carbon\Carbon;

class AnalyticsRange
{
    /**
     * Resolve a from/to query-string pair into a bounded reporting window:
     * defaults to the last 7 days, clamps `to` to the space's today, swaps back
     * to the default on inverted ranges, and clamps the span to 365 days.
     *
     * Nothing downstream can report on a day that has not happened yet, and
     * only the web date picker used to say so — it disables future days, while
     * REST and MCP took whatever they were given. An agent asking for "this
     * month" on 6 July sent `to=2026-07-31` and got three lies for one input:
     * the payload counted 31 days in the range, so the page read "4 posts over
     * 3 of 31 days"; the series emitted 25 trailing points with null values, so
     * the chart's x-axis ran a month into the future; and the comparison cohort
     * slid back by that inflated span, so every change_pct measured against the
     * wrong window. `to` is therefore pinned to the space's today here rather
     * than in a form request, because this is the one choke point the page,
     * REST, MCP and the CSV export all pass through.
     *
     * Today is partially elapsed, not absent, so the clamped `to` still gets
     * endOfDay() — the window ends tonight and today's posts count.
     *
     * A range that is wholly in the future — an agent asking for next month —
     * survives the clamp as an inversion (`to` is today, `from` is later), and
     * falls back to the default week alongside a genuinely inverted range,
     * because both are the same request: a window that cannot be reported on.
     * The alternative, clamping `from` to today as well, would answer with a
     * one-day window nobody asked for; the default week is the window every
     * surface already documents, and `range.from`/`range.to` echo it, so the
     * payload names what was actually measured instead of labelling an empty
     * future window as a real one.
     *
     * The `to` clamp runs before the 365-day clamp deliberately. The span is
     * measured back from `to`, so clamping second would spend the allowance on
     * days that do not exist yet: `from=2025-01-01&to=2026-12-31` would answer
     * with 202 days instead of the 365 that are actually available. Clamping
     * first only ever moves `from` forward, so it cannot invert the range.
     *
     * `from` is taken to its day boundary before the inversion test rather than
     * after, because the clamp lands `to` on today's midnight while an input can
     * carry a time of day — `from=2026-07-20T00:00:00Z` reads as noon in
     * Auckland — and comparing the two as instants would read a plain request
     * for today as inverted and answer it with last week.
     *
     * "Today" resolves in the organization timezone. Three authorities used to
     * disagree about which day a date meant — the chart bucketed on UTC, the
     * CSV stamped organization-timezone times onto a UTC-filtered range, and the date
     * picker sent browser-local midnight — so a post near midnight landed on
     * different days depending on where it was read.
     *
     * The returned Carbons carry that timezone, so they are the right instants
     * but the wrong wall clock for a query binding. Filtering on them belongs
     * to Post::publishedBetween(), which converts; a comparison against a DATE
     * column (metric_snapshots.date) uses their local date strings instead, so
     * the user's day is the day.
     *
     * An input that carries its own offset — the ISO instant the documented
     * `date` parameter accepts, and anything a browser puts in the query
     * string — is converted into the organization timezone before the day boundaries
     * are taken. Carbon keeps the offset it was given and ignores the timezone
     * argument, so `2026-07-06T00:00:00Z` used to take its midnight in UTC
     * while the payload went on labelling the window Pacific/Auckland: eight
     * days plotted under a `days=7` header, a post published Auckland 07-13
     * counted and one published Auckland 07-06 dropped. The two input forms
     * also render one cache key, so they have to select one window.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function parse(mixed $fromInput, mixed $toInput, string $timezone = 'UTC'): array
    {
        $today = Carbon::today($timezone);
        $defaultFrom = $today->copy()->subDays(6);
        $defaultTo = $today->copy();

        $parse = function (mixed $value) use ($timezone): ?Carbon {
            if (! is_string($value) || trim($value) === '') {
                return null;
            }

            return rescue(fn () => Carbon::parse($value, $timezone)->setTimezone($timezone), null, false);
        };

        $from = ($parse($fromInput) ?? $defaultFrom)->startOfDay();
        $to = $parse($toInput) ?? $defaultTo;

        if ($to->gt($today)) {
            $to = $today->copy();
        }

        if ($to->lt($from)) {
            [$from, $to] = [$defaultFrom, $defaultTo];
        }

        if ($from->diffInDays($to) > 365) {
            $from = $to->copy()->subDays(365);
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }
}
