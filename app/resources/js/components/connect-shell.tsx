import { Head } from "@inertiajs/react";
import type { ReactNode } from "react";
import { cn } from "@/shared/lib/utils";

/**
 * The frame every client-connect page sits in. The visitor is an agency's
 * client with no Zilfu account, so the agency leads and Zilfu signs off at the
 * bottom; there is no app chrome and no way into the app.
 */
export function ConnectShell({
  title,
  wide = false,
  children,
}: {
  title: string;
  /** Two-column pages need the room; single messages read better narrow. */
  wide?: boolean;
  children: ReactNode;
}) {
  return (
    <>
      <Head title={`${title} — Zilfu`}>
        <meta name="robots" content="noindex, nofollow" />
      </Head>
      <main className="relative flex min-h-svh justify-center overflow-hidden bg-muted/30 px-4 py-10 text-foreground sm:items-center sm:px-6 sm:py-14">
        <div
          aria-hidden
          className="pointer-events-none absolute inset-x-0 top-0 h-72 bg-[radial-gradient(ellipse_at_top,color-mix(in_oklab,var(--color-primary)_14%,transparent),transparent_70%)]"
        />
        <div className={cn("relative flex w-full flex-col gap-5", wide ? "max-w-5xl" : "max-w-lg")}>
          <div className="rounded-2xl border border-border/70 bg-card p-6 shadow-lg shadow-black/5 sm:p-8 lg:p-10">
            {children}
          </div>
          <p className="flex items-center justify-center gap-1.5 text-xs text-muted-foreground">
            <img src="/apple-touch-icon.png" alt="" className="size-4 rounded" />
            Secured by Zilfu
          </p>
        </div>
      </main>
    </>
  );
}
