/**
 * Browser telemetry settings. The server reads them from its environment on each
 * request (telemetry-config.server.ts) and puts them on the page, so no key is
 * ever built into the image and one image serves every deployment.
 */
export interface TelemetrySettings {
  posthogKey: string | null;
  posthogHost: string | null;
  cookieDomain: string | null;
}

declare global {
  interface Window {
    __ZILFU_TELEMETRY__?: Partial<TelemetrySettings>;
  }
}

/** Inline script for <head>; it runs before the app's modules load. */
export function telemetryScript(settings: TelemetrySettings) {
  // Escape "<" so a value can never close the script tag.
  return `window.__ZILFU_TELEMETRY__ = ${JSON.stringify(settings).replace(/</g, "\\u003c")};`;
}

/** Empty during server rendering, where telemetry is built but never started. */
export function readTelemetrySettings(): Partial<TelemetrySettings> {
  // oxlint-disable-next-line eslint/no-underscore-dangle -- public configuration from the server
  return typeof window === "undefined" ? {} : (window.__ZILFU_TELEMETRY__ ?? {});
}
