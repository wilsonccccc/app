import { usePage } from "@inertiajs/react";
import * as Sentry from "@sentry/react";
import type { CSSProperties, ReactNode } from "react";
import { APP_BANNER_HEIGHT, AppBanners } from "@/components/app-banners";
import { ErrorFallback } from "@/components/error-fallback";
import { BackofficeSidebar } from "@/components/sidebar/backoffice-sidebar";
import { MobileBar } from "@/components/sidebar/mobile-bar";
import { SidebarInset, SidebarProvider } from "@/components/ui/sidebar";
import { useAppBanners } from "@/shared/hooks/use-app-banners";

/**
 * The shell for /backoffice.
 *
 * The same chrome as AppLayout — the floating sidebar, the mobile bar, the
 * per-page error boundary — around a different sidebar. What it deliberately
 * leaves out is everything AppLayout carries for one workspace: the Settings
 * sheet, the OAuth toast, the inbox notifications. All three are scoped to the
 * current space, and these pages read across every organization in the product,
 * so here they would be chrome for a workspace nobody is looking at.
 *
 * The impersonation banner stays, because impersonating is started from these
 * very pages and the bar is how you get back out.
 */
export function BackofficeLayout({ children, title }: { children: ReactNode; title?: string }) {
  const banners = useAppBanners();
  const { component } = usePage();

  return (
    <SidebarProvider
      // The bars are fixed, so they occupy no space of their own: the padding
      // reserves the room and `--app-banner-h` walks everything
      // viewport-anchored down past the stack. Mirrors AppLayout.
      className={banners.count > 0 ? "pt-(--app-banner-h)" : undefined}
      style={
        banners.count > 0
          ? ({
              "--app-banner-h": `calc(${banners.count} * ${APP_BANNER_HEIGHT})`,
            } as CSSProperties)
          : undefined
      }
    >
      <AppBanners banners={banners} />
      <BackofficeSidebar />
      {/* Below md a card page paints the inset in its own colour, so the bar
          above it reads as the top of the card rather than a band of chrome. */}
      <SidebarInset className="max-md:has-data-[shell=card]:bg-sidebar">
        <MobileBar title={title} />
        <main className="flex-1 p-4 pt-0">
          {/* Keyed by page component so navigating away clears the fallback;
              query-string changes (search, pagination) leave it mounted. */}
          <Sentry.ErrorBoundary key={component} fallback={<ErrorFallback className="min-h-96" />}>
            {children}
          </Sentry.ErrorBoundary>
        </main>
      </SidebarInset>
    </SidebarProvider>
  );
}
