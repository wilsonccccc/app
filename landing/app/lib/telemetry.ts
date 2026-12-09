import { createTelemetry } from "@zilfu/telemetry";

// Construction is safe during SSR; ConsentManager starts it in the browser.
export const telemetry = createTelemetry({
  surface: "landing",
  cookieDomain: import.meta.env.VITE_TELEMETRY_COOKIE_DOMAIN || "zilfu.app",
  posthog: {
    key: import.meta.env.VITE_POSTHOG_KEY,
    apiHost: import.meta.env.VITE_POSTHOG_HOST || "https://eu.i.posthog.com",
    uiHost: "https://eu.posthog.com",
  },
});
