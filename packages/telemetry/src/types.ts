export interface ConsentState {
  analytics: boolean;
}

export type ConsentCategory = keyof ConsentState;
export type EventProperties = Record<string, unknown>;

export interface TelemetryUser {
  id: string;
  email?: string;
  name?: string;
}

export interface TelemetryConfig {
  surface: "app" | "landing";
  cookieDomain?: string;
  posthog?: {
    key?: string;
    apiHost: string;
    uiHost: string;
  };
  disabled?: boolean;
  user?: TelemetryUser | null;
}

export interface ConsentSnapshot {
  ready: boolean;
  consent: ConsentState | null;
  settingsOpen: boolean;
}
