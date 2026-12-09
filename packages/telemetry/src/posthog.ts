import type { PostHog } from "posthog-js";
import type { EventProperties, TelemetryConfig, TelemetryUser } from "./types";

export function createPostHogTracker(config: TelemetryConfig, cookieDomain?: string) {
  let clientPromise: Promise<PostHog | null> | undefined;
  let loadedClient: PostHog | undefined;
  let granted = false;
  let user = config.user;
  let appliedConsent: boolean | undefined;
  let identifiedId: string | null = null;
  let capturingPageview = false;

  function sync(client: PostHog, refreshConsent = false): void {
    // Purging vendor storage can remove the SDK's own rejection marker.
    if (appliedConsent !== granted || (refreshConsent && !granted)) {
      if (granted) {
        client.opt_in_capturing();
      } else {
        // Clear loaded identity even when storage cleanup already removed its consent marker.
        if (appliedConsent === true || client.get_property("$user_id")) {
          client.reset(true);
        }

        client.opt_out_capturing();
        identifiedId = null;
      }

      appliedConsent = granted;
      client.register({ surface: config.surface });
    }

    if (granted && user !== undefined) {
      if (user) {
        if (user.id !== identifiedId) {
          client.identify(user.id, { email: user.email, name: user.name });
        }
      } else if (identifiedId || client.get_property("$user_id")) {
        client.reset();
        client.register({ surface: config.surface });
      }

      identifiedId = user?.id ?? null;
    }
  }

  function load(): Promise<PostHog | null> {
    const options = config.posthog;
    const key = options?.key;

    if (config.disabled || !options || !key) {
      return Promise.resolve(null);
    }

    clientPromise ??= import("posthog-js")
      .then(({ default: client }) => {
        client.init(key, {
          api_host: options.apiHost,
          ui_host: options.uiHost,
          capture_pageview: false,
          capture_pageleave: true,
          // Consent transitions can still emit SDK pageviews; routers own every view.
          before_send: (event) => {
            return event?.event === "$pageview" && !capturingPageview ? null : event;
          },
          persistence: "localStorage+cookie",
          cross_subdomain_cookie: Boolean(cookieDomain),
          // Preserve Zilfu's existing policy: cookieless until analytics is granted.
          cookieless_mode: "on_reject",
        });
        loadedClient = client;
        sync(client);

        return client;
      })
      .catch(() => {
        // A blocked analytics download must never interrupt the application.
        clientPromise = undefined;

        return null;
      });

    return clientPromise;
  }

  return {
    async applyConsent(next: boolean): Promise<void> {
      granted = next;
      if (loadedClient) {
        sync(loadedClient, true);

        return;
      }

      const client = await load();

      if (client) {
        sync(client);
      }
    },
    async identify(next: TelemetryUser | null): Promise<void> {
      user = next;
      const client = await load();

      if (client) {
        sync(client);
      }
    },
    async capture(name: string, properties?: EventProperties): Promise<void> {
      const client = await load();

      if (client) {
        sync(client);
        capturingPageview = name === "$pageview";
        try {
          client.capture(name, { ...properties, surface: config.surface });
        } finally {
          capturingPageview = false;
        }
      }
    },
  };
}
