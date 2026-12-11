import type { TelemetrySettings } from "~/lib/telemetry-config";

/** Same variables as the app's config/telemetry.php, so one settings file serves both. */
export function telemetrySettings(): TelemetrySettings {
  return {
    posthogKey: process.env.POSTHOG_KEY || null,
    posthogHost: process.env.POSTHOG_HOST || null,
    cookieDomain: process.env.TELEMETRY_COOKIE_DOMAIN || null,
  };
}
