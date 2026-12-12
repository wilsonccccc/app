<?php

namespace App\Services\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\Space;
use Carbon\Carbon;

class FreeSlots
{
    /**
     * The next posting times in the space's weekly schedule that no scheduled
     * post has taken yet, soonest first, nine at most.
     *
     * @return list<array{datetime: string, timestamp_ms: int, label: string}>
     */
    public function upcoming(Space $space): array
    {
        $slots = $space->slots()->orderBy('day_of_week')->orderBy('time')->get();

        if ($slots->isEmpty()) {
            return [];
        }

        $timezone = $space->timezone ?? 'UTC';
        $now = Carbon::now($timezone);
        $candidates = collect();

        foreach ($slots as $slot) {
            for ($week = 0; $week < 12; $week++) {
                $candidate = $now->copy()
                    ->startOfWeek(Carbon::MONDAY)
                    ->addWeeks($week)
                    ->addDays($slot->day_of_week - 1);

                [$hours, $minutes] = explode(':', $slot->time);
                $candidate->setTime((int) $hours, (int) $minutes, 0);

                if ($candidate->lte($now)) {
                    continue;
                }

                $candidates->push([
                    'local' => $candidate->copy(),
                    'utc' => $candidate->copy()->utc(),
                ]);
            }
        }

        $candidates = $candidates->sortBy(fn ($c) => $c['utc']->timestamp)->values();

        $accountIds = $space->accounts()->pluck('id');

        $occupiedTimestamps = [];
        if ($accountIds->isNotEmpty() && $candidates->isNotEmpty()) {
            $utcDatetimes = $candidates->pluck('utc')->map(fn ($dt) => $dt->format('Y-m-d H:i:s'));

            $occupiedTimestamps = Post::query()
                ->whereIn('account_id', $accountIds)
                ->whereNull('parent_id')
                ->whereIn('status', [PostStatus::Scheduled, PostStatus::Processing])
                ->whereIn('scheduled_at', $utcDatetimes)
                ->pluck('scheduled_at')
                ->map(fn ($dt) => Carbon::parse($dt)->format('Y-m-d H:i:s'))
                ->toArray();
        }

        return $candidates
            ->filter(fn ($c) => ! in_array($c['utc']->format('Y-m-d H:i:s'), $occupiedTimestamps))
            ->take(9)
            ->map(fn ($c) => [
                'datetime' => $c['utc']->toIso8601String(),
                'timestamp_ms' => $c['utc']->getTimestampMs(),
                'label' => $c['local']->format('D, M j \a\t H:i').' (GMT'.$c['local']->format('P').')',
            ])
            ->values()
            ->all();
    }
}
