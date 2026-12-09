import type { Quota } from "@/shared/types";

/** True when a numeric limit exists and usage has reached (or passed) it; a null limit means unlimited. */
export function hasReachedLimit(used: number, limit: number | null): boolean {
  return limit !== null && used >= limit;
}

/**
 * How full a usage meter should read, 0–100. An unlimited plan has no fraction
 * to fill, so it reads empty rather than full; overshooting a limit clamps.
 */
export function quotaFillPercent(used: number, limit: number | null): number {
  if (limit === null) {
    return 0;
  }

  return Math.min(100, Math.round((used / Math.max(limit, 1)) * 100));
}

/** True when the space's connected-account quota is exhausted. Gifted spaces are never capped. */
export function isAtAccountCapacity(quota: Quota | null): boolean {
  return (
    quota !== null &&
    !quota.is_gifted &&
    hasReachedLimit(quota.accounts_used, quota.max_connectable_accounts)
  );
}
