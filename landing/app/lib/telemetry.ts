import { createTelemetry } from "@zilfu/telemetry";
import { readTelemetrySettings } from "~/lib/telemetry-config";

const settings = readTelemetrySettings();

// Construction is safe during SSR; ConsentManager starts it in the browser.
export const telemetry = createTelemetry({
  surface: "landing",
  cookieDomain: settings.cookieDomain || "zilfu.app",
  posthog: {
    key: settings.posthogKey || undefined,
    apiHost: settings.posthogHost || "https://eu.i.posthog.com",
    uiHost: "https://eu.posthog.com",
  },
});
