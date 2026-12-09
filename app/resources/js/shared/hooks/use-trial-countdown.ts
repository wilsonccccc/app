import { usePage } from "@inertiajs/react";
import { usePermissions } from "./use-permissions";

const DAY_MS = 86_400_000;

/** Whole days left, rounded up, so the last few hours still read as one day. */
export function trialDaysLeft(endsAt: string, now: number = Date.now()): number {
  return Math.max(1, Math.ceil((Date.parse(endsAt) - now) / DAY_MS));
}

/**
 * Days left in a trial that will end with everything paused, for the owner,
 * who is the only one who can add the card; null otherwise. A trial with a
 * card on file converts by itself, and a cancelled one has no end left to
 * avert (the server sends no `trial_ends_at` for it).
 */
export function useTrialCountdown(): { days: number } | null {
  const { quota } = usePage().props;
  const { isOwner } = usePermissions();

  if (!isOwner || !quota?.on_trial || quota.has_payment_method || !quota.trial_ends_at) {
    return null;
  }

  return { days: trialDaysLeft(quota.trial_ends_at) };
}
