import { createTelemetry } from "@zilfu/telemetry";
import { telemetryConfig } from "./telemetry-config";

const config = telemetryConfig();

export const privacyUrl = config.privacyUrl ?? "/privacy";

/** Without analytics there is nothing to consent to, so nobody is asked. */
export const asksForConsent = Boolean(config.posthogKey);

export const telemetry = createTelemetry({
  surface: "app",
  cookieDomain: config.cookieDomain ?? undefined,
  posthog:
    config.posthogKey && config.posthogHost
      ? {
          key: config.posthogKey,
          apiHost: config.posthogHost,
          uiHost: "https://eu.posthog.com",
        }
      : undefined,
  user: config.user,
  disabled: config.disabled,
});
