import { usePage } from "@inertiajs/react";
import type { PlatformIncident } from "@/shared/types";
import { usePermissions } from "./use-permissions";

export interface PinnedBanners {
  impersonating: boolean;
  /** Who is being impersonated — the shared props' user is already them. */
  impersonatedName?: string;
  /** A charge Stripe could not take, as seen by the one reader who can settle it. */
  paymentFailed: boolean;
  /** Confirmed upstream incidents affecting a platform connected to this space. */
  platformIncidents: PlatformIncident[];
  /** How many bars the shell has to reserve room for. */
  count: number;
}

/**
 * What the shell has pinned across the top of the window.
 *
 * One hook for both the strip and the room it takes: the bars are fixed, so
 * the layout reserves their height by counting them, and a count derived
 * anywhere else could disagree with what is on screen. A borrowed session, a
 * failed charge, and a confirmed provider incident qualify; connection health
 * stays on the account rows, and a trial's countdown in the sidebar. All are
 * decided here rather than inside the
 * strip, for the same reason the count is derived rather than hardcoded:
 * neither can then drift from what renders.
 */
export function useAppBanners(): PinnedBanners {
  const { impersonating, auth, quota, platform_incidents: platformIncidents } = usePage().props;
  const { isOwner } = usePermissions();

  // Gated on ownership the way the connection alert is gated on the permission
  // that repairs it: `/settings/subscription` bounces everyone else to the posts
  // list and the sidebar hides its entry from them, so to a member this would be
  // a permanent warning about someone else's card, pointing at a door that does
  // not open. The quota prop is the owner's either way — it is scoped to whoever
  // pays for the space, not to whoever is reading.
  const paymentFailed = isOwner && (quota?.past_due ?? false);

  return {
    impersonating,
    impersonatedName: auth.user?.name,
    paymentFailed,
    platformIncidents,
    count:
      (impersonating ? 1 : 0) + (paymentFailed ? 1 : 0) + (platformIncidents.length > 0 ? 1 : 0),
  };
}
