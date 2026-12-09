import { Head, Link, usePoll } from "@inertiajs/react";
import {
  CircleCheckIcon,
  CircleQuestionMarkIcon,
  ExternalLinkIcon,
  TriangleAlertIcon,
} from "lucide-react";
import type { ComponentType, SVGProps } from "react";
import type { PlatformProviderStatus } from "@/shared/types";

interface Props {
  providers: PlatformProviderStatus[];
}

type StatusPresentation = {
  label: string;
  icon: ComponentType<SVGProps<SVGSVGElement>>;
  iconClassName: string;
};

const statusPresentation: Record<PlatformProviderStatus["status"], StatusPresentation> = {
  operational: {
    label: "Operational",
    icon: CircleCheckIcon,
    iconClassName: "text-emerald-600 dark:text-emerald-400",
  },
  degraded: {
    label: "Provider disruption",
    icon: TriangleAlertIcon,
    iconClassName: "text-amber-600 dark:text-amber-400",
  },
  unknown: {
    label: "Status unavailable",
    icon: CircleQuestionMarkIcon,
    iconClassName: "text-muted-foreground",
  },
};

function checkedAt(value: string | null): string {
  if (value === null) {
    return "Awaiting a fresh check";
  }

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return "Check time unavailable";
  }

  return `Checked ${new Intl.DateTimeFormat("en-US", {
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit",
    timeZone: "UTC",
    timeZoneName: "short",
  }).format(date)}`;
}

export default function Status({ providers }: Props) {
  usePoll(60_000, { only: ["providers"] });

  const hasDisruption = providers.some((provider) => {
    return provider.status === "degraded";
  });

  const hasUnknown = providers.some((provider) => {
    return provider.status === "unknown";
  });

  const summary = hasDisruption
    ? {
        title: "A provider incident is affecting publishing",
        description:
          "The disruption is upstream at one or more social platforms. Zilfu will keep trying scheduled posts.",
        icon: TriangleAlertIcon,
        className:
          "bg-amber-50 text-amber-950 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-50",
        iconClassName: "text-amber-600 dark:text-amber-400",
      }
    : hasUnknown
      ? {
          title: "Some provider checks are unavailable",
          description:
            "There is no confirmed disruption, but one or more status sources have not returned a fresh answer.",
          icon: CircleQuestionMarkIcon,
          className: "bg-muted text-foreground ring-border",
          iconClassName: "text-muted-foreground",
        }
      : {
          title: "All monitored APIs are operational",
          description: "No social platform incidents affecting publishing are currently reported.",
          icon: CircleCheckIcon,
          className:
            "bg-emerald-50 text-emerald-950 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-50",
          iconClassName: "text-emerald-600 dark:text-emerald-400",
        };

  const SummaryIcon = summary.icon;

  return (
    <>
      <Head title="Platform status — Zilfu">
        <meta
          name="description"
          content="Current publishing API status for social platforms monitored by Zilfu."
        />
      </Head>

      <div className="min-h-screen bg-background px-5 py-8 sm:px-8 sm:py-12">
        <main className="mx-auto w-full max-w-3xl">
          <Link href="/" className="text-lg font-semibold tracking-tight">
            Zilfu
          </Link>

          <div className="mt-10">
            <p className="text-sm font-medium text-primary">Platform status</p>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
              Publishing dependencies
            </h1>
            <p className="mt-3 max-w-2xl text-muted-foreground">
              Live answers from the official status sources for the social APIs Zilfu uses to
              publish your posts.
            </p>
          </div>

          <section
            aria-live="polite"
            className={`mt-8 flex gap-4 rounded-xl p-5 ring-1 ${summary.className}`}
          >
            <SummaryIcon className={`mt-0.5 size-5 shrink-0 ${summary.iconClassName}`} />
            <div>
              <h2 className="font-medium">{summary.title}</h2>
              <p className="mt-1 text-sm opacity-75">{summary.description}</p>
            </div>
          </section>

          <section className="mt-6 overflow-hidden rounded-xl bg-card shadow-xs ring-1 ring-foreground/10">
            <h2 className="sr-only">Provider status</h2>
            <div className="divide-y">
              {providers.map((provider) => {
                const presentation = statusPresentation[provider.status];
                const StatusIcon = presentation.icon;

                return (
                  <article
                    key={provider.id}
                    className="flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-6"
                  >
                    <div className="flex min-w-0 gap-3">
                      <StatusIcon
                        className={`mt-0.5 size-5 shrink-0 ${presentation.iconClassName}`}
                      />
                      <div className="min-w-0">
                        <h3 className="font-medium">{provider.name}</h3>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                          {provider.platforms.join(", ")}
                        </p>
                        {provider.notices.map((notice) => {
                          return (
                            <p
                              key={notice}
                              className="mt-2 text-xs font-medium text-amber-700 dark:text-amber-400"
                            >
                              {notice}
                            </p>
                          );
                        })}
                      </div>
                    </div>

                    <div className="flex shrink-0 items-center justify-between gap-5 pl-8 sm:justify-end sm:pl-0">
                      <div className="text-left sm:text-right">
                        <p className="text-sm font-medium">{presentation.label}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                          {checkedAt(provider.checked_at)}
                        </p>
                      </div>
                      <a
                        href={provider.status_url}
                        target="_blank"
                        rel="noreferrer"
                        aria-label={`Open ${provider.name} status page`}
                        className="rounded-md p-2 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                      >
                        <ExternalLinkIcon className="size-4" />
                      </a>
                    </div>
                  </article>
                );
              })}
            </div>
          </section>

          <p className="mt-5 text-center text-xs text-muted-foreground">
            Provider feeds are checked every five minutes. This page refreshes automatically.
          </p>
        </main>
      </div>
    </>
  );
}
