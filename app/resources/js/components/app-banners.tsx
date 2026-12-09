import { Link, router } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { ExternalLinkIcon, TriangleAlertIcon, VenetianMaskIcon } from "lucide-react";
import type { ReactNode } from "react";
import type { PinnedBanners } from "@/shared/hooks/use-app-banners";
import { cn } from "@/shared/lib/utils";

/**
 * The height of one bar.
 *
 * Exported rather than inferred: the bars are fixed to the viewport so they
 * span the sidebar too, and fixed elements take up no space. The shell pushes
 * both columns down by this much per bar, so it has to be one number, not two.
 */
export const APP_BANNER_HEIGHT = "2.5rem";

/**
 * Everything the window has pinned across its top, stacked in one strip.
 *
 * A borrowed session, a charge that failed, and a confirmed provider incident
 * earn a bar. A broken individual connection does not: account rows carry that
 * signal against the account it is actually about, beside the menu that repairs
 * it.
 *
 * Fixed rather than scrolled with the page, and deliberately not dismissible:
 * each condition is still true after the reader looks away.
 */
export function AppBanners({ banners }: { banners: PinnedBanners }) {
  return (
    <div className="fixed inset-x-0 top-0 z-50">
      {/* Impersonation sits above the failed charge: it frames everything below
          it, that bar included, since the card being warned about belongs to
          the impersonated user rather than the reader. */}
      {banners.impersonating && <ImpersonationBanner name={banners.impersonatedName} />}
      {banners.paymentFailed && <PaymentFailedBanner />}
      {banners.platformIncidents.length > 0 && (
        <PlatformIncidentBanner incidents={banners.platformIncidents} />
      )}
    </div>
  );
}

function PlatformIncidentBanner({ incidents }: { incidents: PinnedBanners["platformIncidents"] }) {
  const names = [
    ...new Set(
      incidents.map((incident) => {
        return incident.name;
      }),
    ),
  ];

  const subject =
    names.length === 1
      ? names[0]
      : names.length === 2
        ? names.join(" and ")
        : `${names.slice(0, -1).join(", ")}, and ${names.at(-1)}`;

  const source = incidents[0];

  return (
    <AppBanner className="bg-amber-600">
      <div className="flex min-w-0 items-center gap-2">
        <TriangleAlertIcon className="size-4 shrink-0" />
        <p className="truncate">
          <span className="font-medium">{subject} API disruption.</span>{" "}
          <span className="hidden text-white/85 sm:inline">Publishing may be delayed.</span>
        </p>
      </div>
      <Button asChild variant="secondary" size="sm" className="h-7 shrink-0 text-xs">
        <a href={source.source_url} target="_blank" rel="noreferrer">
          View status
          <ExternalLinkIcon className="size-3" />
        </a>
      </Button>
    </AppBanner>
  );
}

/** One bar in the strip: fixed height, what happened on the left, the way out on the right. */
function AppBanner({ className, children }: { className: string; children: ReactNode }) {
  return (
    <div
      className={cn(
        "flex h-10 items-center justify-between gap-3 px-4 text-sm text-white",
        className,
      )}
    >
      {children}
    </div>
  );
}

/**
 * A charge Stripe could not take.
 *
 * The only in-product sign that anything is wrong: past-due subscriptions are
 * deliberately kept active, so every plan cap survives the whole retry window
 * and the product behaves exactly as it did the day before. Miss Stripe's email
 * and the first symptom is the cancellation, about three weeks later.
 */
function PaymentFailedBanner() {
  return (
    <AppBanner className="bg-destructive">
      <div className="flex min-w-0 items-center gap-2">
        <TriangleAlertIcon className="size-4 shrink-0" />
        <p className="truncate">
          <span className="font-medium">Payment failed.</span>{" "}
          {/* The headline alone carries the alert; the explanation is the first
              thing to give up when the viewport is narrow. */}
          <span className="hidden text-white/85 sm:inline">
            Your plan keeps working while the card is retried, then it cancels.
          </span>
        </p>
      </div>
      <Button asChild variant="secondary" size="sm" className="h-7 shrink-0 text-xs">
        <Link href="/settings/subscription">Update card</Link>
      </Button>
    </AppBanner>
  );
}

/**
 * Whose account this is, for whoever is borrowing it.
 *
 * Violet rather than the amber it used to wear: amber means a degraded
 * connection wherever it appears in the shell, and one colour saying two things
 * reads as a single message.
 */
function ImpersonationBanner({ name }: { name?: string }) {
  return (
    <AppBanner className="bg-violet-600">
      <div className="flex min-w-0 items-center gap-2">
        <VenetianMaskIcon className="size-4 shrink-0" />
        <p className="truncate font-medium">{name ? `Impersonating ${name}` : "Impersonating"}</p>
      </div>
      <Button
        variant="secondary"
        size="sm"
        className="h-7 shrink-0 text-xs"
        onClick={() => {
          return router.post("/backoffice/impersonate/stop");
        }}
      >
        Stop
      </Button>
    </AppBanner>
  );
}
