import { consentManifest, readStoredConsent, writeStoredConsent } from "./consent";
import { purgeVendorStorage, resolveCookieDomain } from "./cookies";
import { createPostHogTracker } from "./posthog";
import type {
  ConsentSnapshot,
  ConsentCategory,
  ConsentState,
  EventProperties,
  TelemetryConfig,
  TelemetryUser,
} from "./types";

const SERVER_SNAPSHOT: ConsentSnapshot = { ready: false, consent: null, settingsOpen: false };

function sameConsent(left: ConsentState | null, right: ConsentState | null): boolean {
  return left === right || (left !== null && right !== null && left.analytics === right.analytics);
}

/** Creating a controller is SSR-safe. Only start() and browser actions touch the DOM. */
export function createTelemetry(config: TelemetryConfig) {
  let snapshot = SERVER_SNAPSHOT;
  let started = false;
  let cookieDomain: string | undefined;
  let analytics: ReturnType<typeof createPostHogTracker> | undefined;
  let lastPage: string | null = null;
  const listeners = new Set<() => void>();

  function publish(next: ConsentSnapshot): void {
    snapshot = next;
    for (const listener of listeners) {
      listener();
    }
  }

  function apply(consent: ConsentState | null): void {
    const previous = snapshot.consent;

    if (snapshot.ready && sameConsent(previous, consent)) {
      return;
    }

    // Clear stale identifiers before SDK initialization, including domain cookies.
    const revoked = (consentManifest.categories as ConsentCategory[]).filter((category) => {
      return !consent?.[category];
    });

    purgeVendorStorage(revoked, cookieDomain);
    void analytics?.applyConsent(consent?.analytics ?? false);

    publish({ ...snapshot, ready: true, consent });
  }

  function refreshConsent(): void {
    if (started) {
      const stored = readStoredConsent();

      apply(stored ? { analytics: stored.analytics } : null);
    }
  }

  function onVisibilityChange(): void {
    if (document.visibilityState === "visible") {
      refreshConsent();
    }
  }

  function start(): void {
    if (started || typeof window === "undefined") {
      return;
    }

    started = true;
    cookieDomain = resolveCookieDomain(config.cookieDomain);
    analytics ??= createPostHogTracker(config, cookieDomain);
    const stored = readStoredConsent();

    if (stored && cookieDomain) {
      writeStoredConsent(stored, cookieDomain, stored.ts);
    }

    apply(stored ? { analytics: stored.analytics } : null);
    window.addEventListener("focus", refreshConsent);
    window.addEventListener("pageshow", refreshConsent);
    document.addEventListener("visibilitychange", onVisibilityChange);
  }

  function stop(): void {
    if (!started) {
      return;
    }

    started = false;
    window.removeEventListener("focus", refreshConsent);
    window.removeEventListener("pageshow", refreshConsent);
    document.removeEventListener("visibilitychange", onVisibilityChange);
  }

  return {
    start,
    stop,
    getSnapshot: () => {
      return snapshot;
    },
    getServerSnapshot: () => {
      return SERVER_SNAPSHOT;
    },
    subscribe(listener: () => void): () => void {
      listeners.add(listener);

      return () => {
        listeners.delete(listener);
      };
    },
    setConsent(consent: ConsentState): void {
      start();
      writeStoredConsent(consent, cookieDomain);
      apply(consent);
      publish({ ...snapshot, settingsOpen: false });
    },
    openSettings(): void {
      start();
      refreshConsent();
      publish({ ...snapshot, settingsOpen: true });
    },
    closeSettings(): void {
      publish({ ...snapshot, settingsOpen: false });
    },
    identify(user: TelemetryUser | null): void {
      start();
      refreshConsent();
      void analytics?.identify(user);
    },
    capture(name: string, properties?: EventProperties): void {
      start();
      refreshConsent();
      void analytics?.capture(name, properties);
    },
    pageview(url: string): void {
      start();
      refreshConsent();
      if (lastPage === url) {
        return;
      }

      lastPage = url;
      void analytics?.capture("$pageview", { $current_url: url });
    },
  };
}

export type Telemetry = ReturnType<typeof createTelemetry>;
