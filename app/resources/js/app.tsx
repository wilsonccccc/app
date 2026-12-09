import "../css/app.css";
import { createInertiaApp, type ResolvedComponent, router } from "@inertiajs/react";
import * as Sentry from "@sentry/react";
import { ConsentManager } from "@zilfu/telemetry/react";
import { Toaster } from "@zilfu/ui/sonner";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { createRoot } from "react-dom/client";
import { ConfirmationProvider } from "@/components/confirmation-provider";
import { ErrorFallback } from "@/components/error-fallback";
import { initializeAppearance, useAppearance } from "@/shared/hooks/use-appearance";
import { installDomGuards } from "@/shared/lib/dom-guards";
import { syncSentryIdentity } from "@/shared/lib/sentry-identity";
import { capture } from "./analytics";
import { bootSupportChat } from "./support";
import { asksForConsent, privacyUrl, telemetry } from "./telemetry";
import { telemetryConfig } from "./telemetry-config";

function AppToaster() {
  const [theme] = useAppearance();

  return <Toaster theme={theme} position="bottom-center" />;
}

initializeAppearance();

// Must run before the first render: it patches the DOM calls React makes
// during commit, so a translated page degrades instead of crashing.
installDomGuards();

// Error monitoring only — no tracing, no replay, and nothing personal beyond
// the account id syncSentryIdentity attaches — so it runs without a consent
// gate, mirroring the backend sentry-laravel setup.
const { sentryDsn, clientPage } = telemetryConfig();

/**
 * Connect-link and client-picker URLs carry a live credential in the path, so
 * it is cut out of everything Sentry sends: the event URL and the navigation
 * breadcrumbs that repeat it.
 */
function redactTokens(url: string): string {
  return url.replace(/\/(connect|oauth\/import)\/[^/?#]+/g, "/$1/[token]");
}

if (sentryDsn) {
  Sentry.init({
    dsn: sentryDsn,
    environment: import.meta.env.PROD ? "production" : "local",
    sendDefaultPii: false,
    beforeSend: (event) => {
      if (event.request?.url) {
        event.request.url = redactTokens(event.request.url);
      }

      return event;
    },
    beforeBreadcrumb: (breadcrumb) => {
      for (const key of ["from", "to", "url"] as const) {
        const value = breadcrumb.data?.[key];

        if (typeof value === "string" && breadcrumb.data) {
          breadcrumb.data[key] = redactTokens(value);
        }
      }

      return breadcrumb;
    },
  });
}

const appName = import.meta.env.VITE_APP_NAME || "Laravel";

// The support chat is always available (not consent-gated), but it runs without
// its floating launcher — see support.ts for why, and nav-support.tsx for the
// way in. Not on client connect pages: the visitor is an agency's client, and
// the URL is a credential a third-party widget has no business seeing.
if (!clientPage) {
  void bootSupportChat();
}

// Controllers flash product events (see CaptureProductEvent) that the browser
// forwards to PostHog. Consumed ids are remembered so cached page props
// reappearing on history navigation don't double-capture.
type PhEvent = { id: string; name: string; properties?: Record<string, unknown> };

const capturedPhEventIds = new Set<string>();

function captureFlashedEvents(props: Record<string, unknown>): void {
  const flash = props.flash as { ph_events?: PhEvent[] | null } | undefined;

  for (const event of flash?.ph_events ?? []) {
    if (capturedPhEventIds.has(event.id)) {
      continue;
    }

    capturedPhEventIds.add(event.id);
    capture(event.name, event.properties);
  }
}

type AuthUser = { id: number | string; email?: string; name?: string };

function syncIdentity(props: Record<string, unknown>): void {
  const auth = props.auth as { user?: AuthUser | null } | undefined;

  if (auth !== undefined) {
    const user = auth.user;

    telemetry.identify(user ? { ...user, id: String(user.id) } : null);
  }
}

router.on("navigate", (event) => {
  syncSentryIdentity(event.detail.page.props);
  syncIdentity(event.detail.page.props);
  captureFlashedEvents(event.detail.page.props);
  telemetry.pageview(window.location.href);
});

createInertiaApp({
  title: (title) => {
    return title ? `${title} - ${appName}` : appName;
  },
  resolve: (name) => {
    // Exclude colocated component tests (pages/*.test.tsx) from the bundle.
    return resolvePageComponent(
      `./pages/${name}.tsx`,
      import.meta.glob<ResolvedComponent>(["./pages/**/*.tsx", "!./pages/**/*.test.tsx"], {
        import: "default",
      }),
    );
  },
  setup({ el, App, props }) {
    syncSentryIdentity(props.initialPage.props);
    syncIdentity(props.initialPage.props);
    captureFlashedEvents(props.initialPage.props);
    telemetry.pageview(window.location.href);
    // Render-phase crashes (e.g. a misbehaving third-party component) show a
    // reload prompt instead of unmounting the root into a white page; the
    // boundary also reports the error to Sentry when a DSN is configured.
    createRoot(el).render(
      <Sentry.ErrorBoundary fallback={<ErrorFallback />}>
        <TooltipProvider>
          <ConfirmationProvider>
            <App {...props} />
          </ConfirmationProvider>
          <AppToaster />
          {asksForConsent && <ConsentManager telemetry={telemetry} privacyUrl={privacyUrl} />}
        </TooltipProvider>
      </Sentry.ErrorBoundary>,
    );
  },
});
