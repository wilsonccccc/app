import type { TelemetryUser } from "@zilfu/telemetry";

/** What views/partials/telemetry-config.blade.php puts on the page. */
interface TelemetryPageConfig {
  privacyUrl?: string;
  user?: TelemetryUser | null;
  disabled?: boolean;
  /** A client connect page, where only first-party code may run. */
  clientPage?: boolean;
  /** Empty unless the server sets them (config/telemetry.php). */
  posthogKey?: string | null;
  posthogHost?: string;
  sentryDsn?: string | null;
  crispWebsiteId?: string | null;
  cookieDomain?: string | null;
}

declare global {
  interface Window {
    __ZILFU_TELEMETRY__?: TelemetryPageConfig;
  }
}

export function telemetryConfig(): TelemetryPageConfig {
  // oxlint-disable-next-line eslint/no-underscore-dangle -- public configuration from Blade
  return window.__ZILFU_TELEMETRY__ ?? {};
}
