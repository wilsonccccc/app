import { usePage, usePoll } from "@inertiajs/react";
import * as Sentry from "@sentry/react";
import { Skeleton } from "@zilfu/ui/skeleton";
import { lazy, Suspense, useMemo } from "react";
import type { CSSProperties, ReactNode } from "react";
import { APP_BANNER_HEIGHT, AppBanners } from "@/components/app-banners";
import { ErrorFallback } from "@/components/error-fallback";
import { AppSidebar } from "@/components/sidebar/app-sidebar";
import { MobileBar } from "@/components/sidebar/mobile-bar";
import { SidebarInset, SidebarProvider } from "@/components/ui/sidebar";
import { OAuthToast } from "@/features/accounts";
import { PlanPickerDialog, TrialOfferDialog } from "@/features/billing";
import { ProductTour } from "@/features/onboarding";
import { SettingsSheet } from "@/features/settings";
import { useAppBanners } from "@/shared/hooks/use-app-banners";
import { PlanPickerProvider } from "@/shared/hooks/use-plan-picker";
import { ProductTourProvider } from "@/shared/hooks/use-product-tour";

/**
 * The Settings sections, split out of the layout chunk.
 *
 * This layout wraps every authenticated page, and these six bodies drag in
 * `@vvo/tzdb`, Command/Popover, the webhook dialogs and the MCP client
 * catalogue behind them — for a panel that is closed on nearly every page view.
 * At most one section is ever open, and opening it already costs a round-trip
 * for its props, so its chunk is fetched alongside them rather than up front.
 */
const AccountsContent = lazy(() => {
  return import("@/features/accounts").then((m) => {
    return { default: m.AccountsContent };
  });
});

const SlotsContent = lazy(() => {
  return import("@/features/slots").then((m) => {
    return { default: m.SlotsContent };
  });
});

const AiAgentsContent = lazy(() => {
  return import("@/features/settings").then((m) => {
    return { default: m.AiAgentsContent };
  });
});

const ApiContent = lazy(() => {
  return import("@/features/settings").then((m) => {
    return { default: m.ApiContent };
  });
});

const WebhooksContent = lazy(() => {
  return import("@/features/webhooks").then((m) => {
    return { default: m.WebhooksContent };
  });
});

/** Local development only, so its chunk is never fetched anywhere else. */
const DevCommandMenu = lazy(() => {
  return import("@/features/dev-tools").then((m) => {
    return { default: m.DevCommandMenu };
  });
});

/** One section's body, holding its shape while the chunk behind it arrives. */
function SettingsSection({ children }: { children: ReactNode }) {
  return (
    <Suspense
      fallback={
        <div className="flex flex-col gap-4">
          <Skeleton className="h-24 w-full" />
          <Skeleton className="h-40 w-full" />
        </div>
      }
    >
      {children}
    </Suspense>
  );
}

export function AppLayout({ children, title }: { children: ReactNode; title?: string }) {
  usePoll(60_000, { only: ["platform_incidents"] });

  const banners = useAppBanners();
  const { component, props } = usePage();
  const settingsPanel = props.settings_panel;

  // Rebuilt only when the panel itself changes: a new object every render would
  // re-render the sheet along with whichever page prop moved.
  const settingsContent = useMemo(() => {
    const content: Partial<
      Record<"accounts" | "posting-times" | "ai-agents" | "api" | "webhooks", ReactNode>
    > = {};

    // Suspense sits around the body rather than the sheet: the chrome and the
    // rail are already here, and blanking them would flash the panel shut.
    if (settingsPanel?.section === "accounts") {
      content.accounts = (
        <SettingsSection>
          <AccountsContent {...settingsPanel.props} />
        </SettingsSection>
      );
    }

    if (settingsPanel?.section === "posting-times") {
      content["posting-times"] = (
        <SettingsSection>
          <SlotsContent {...settingsPanel.props} />
        </SettingsSection>
      );
    }

    if (settingsPanel?.section === "ai-agents") {
      content["ai-agents"] = (
        <SettingsSection>
          <AiAgentsContent {...settingsPanel.props} embedded />
        </SettingsSection>
      );
    }

    if (settingsPanel?.section === "api") {
      content.api = (
        <SettingsSection>
          <ApiContent {...settingsPanel.props} embedded />
        </SettingsSection>
      );
    }

    if (settingsPanel?.section === "webhooks") {
      content.webhooks = (
        <SettingsSection>
          <WebhooksContent {...settingsPanel.props} embedded />
        </SettingsSection>
      );
    }

    return content;
  }, [settingsPanel]);

  return (
    <PlanPickerProvider>
      <ProductTourProvider>
        <SidebarProvider
          // The bars are fixed so they span the sidebar as well as the content,
          // which means they occupy no space of their own: the padding reserves
          // the room, and `--app-banner-h` walks everything viewport-anchored —
          // the fixed sidebar, every in-page sticky header — down past the stack.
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
          <OAuthToast />
          <TrialOfferDialog />
          <PlanPickerDialog />
          <ProductTour />
          {props.dev_tools && (
            <Suspense fallback={null}>
              <DevCommandMenu />
            </Suspense>
          )}
          <SettingsSheet sectionContent={settingsContent} />
          <AppSidebar />
          {/* Below md a card page paints the inset in its own colour, so the bar
            above it reads as the top of the card rather than a band of chrome. */}
          <SidebarInset className="max-md:has-data-[shell=card]:bg-sidebar">
            <MobileBar title={title} />
            <main className="flex-1 p-4 pt-0">
              {/* A crash in one page shouldn't take the shell with it — the root
                boundary in app.tsx stays as the backstop for the shell itself.
                Keyed by page component so navigating away clears the fallback;
                query-string changes (filters, pagination) leave it mounted. */}
              <Sentry.ErrorBoundary
                key={component}
                fallback={<ErrorFallback className="min-h-96" />}
              >
                {children}
              </Sentry.ErrorBoundary>
            </main>
          </SidebarInset>
        </SidebarProvider>
      </ProductTourProvider>
    </PlanPickerProvider>
  );
}
