import type { PostHog } from "posthog-js";
import { describe, expect, it, vi } from "vitest";
import { purgeVendorStorage } from "../src/cookies";
import { createPostHogTracker } from "../src/posthog";

const observed = vi.hoisted(() => {
  return { events: [] as { event: string; properties: Record<string, unknown> }[] };
});

vi.mock("posthog-js", async (importOriginal) => {
  const sdk = await importOriginal<typeof import("posthog-js")>();
  const client = new sdk.PostHog();
  const init = client.init.bind(client);

  vi.spyOn(client, "init").mockImplementation((token, options) => {
    return init(token, {
      ...options,
      autocapture: false,
      disable_external_dependency_loading: true,
      advanced_disable_flags: true,
      before_send: (event) => {
        const filter = options?.before_send;

        if (typeof filter !== "function") {
          throw new Error("Expected the telemetry pageview filter");
        }

        const filtered = filter(event);

        if (filtered) {
          observed.events.push(filtered);
        }

        // Observe SDK output without sending analytics from the test runner.
        return null;
      },
    });
  });

  return { ...sdk, default: client };
});

describe("PostHog SDK integration", () => {
  it("records only router pageviews across consent transitions and preserves page leaves", async () => {
    vi.spyOn(XMLHttpRequest.prototype, "send").mockImplementation(() => {});
    const visibility = vi.spyOn(document, "visibilityState", "get").mockReturnValue("hidden");

    const tracker = createPostHogTracker({
      surface: "landing",
      user: { id: "42", email: "person@example.com" },
      posthog: {
        key: "ph_sdk_test",
        apiHost: "https://analytics.example",
        uiHost: "https://eu.posthog.com",
      },
    });

    await tracker.applyConsent(false);
    await tracker.capture("$pageview", { $current_url: window.location.href });
    expect(
      observed.events.filter((event) => {
        return event.event === "$pageview";
      }),
    ).toHaveLength(1);

    visibility.mockReturnValue("visible");
    document.dispatchEvent(new Event("visibilitychange"));
    expect(
      observed.events.filter((event) => {
        return event.event === "$pageview";
      }),
    ).toHaveLength(1);

    await tracker.applyConsent(true);
    purgeVendorStorage(["analytics"], "zilfu.app");
    await tracker.applyConsent(false);
    await tracker.capture("after_withdrawal");

    const withdrawn = observed.events.find((event) => {
      return event.event === "after_withdrawal";
    });

    expect(withdrawn?.properties).not.toHaveProperty("$user_id");
    expect(withdrawn?.properties.$is_identified).toBe(false);
    expect(withdrawn?.properties.distinct_id).toBe("$posthog_cookieless");

    // Repeating the rejection keeps analytics cookieless.
    purgeVendorStorage(["analytics"], "zilfu.app");
    await tracker.applyConsent(false);
    await tracker.capture("still_cookieless");
    expect(
      observed.events.some((event) => {
        return event.event === "still_cookieless";
      }),
    ).toBe(true);
    await tracker.capture("$pageview", { $current_url: "https://app.zilfu.app/pricing" });
    expect(
      observed.events.filter((event) => {
        return event.event === "$pageview";
      }),
    ).toHaveLength(2);
    expect(
      observed.events
        .filter((event) => {
          return event.event === "$pageview";
        })
        .every((event) => {
          return event.properties.surface === "landing";
        }),
    ).toBe(true);

    const { default: client }: { default: PostHog } = await import("posthog-js");

    expect(client.config.capture_pageleave).toBe(true);
    window.dispatchEvent(new Event("pagehide"));
    expect(
      observed.events.filter((event) => {
        return event.event === "$pageleave";
      }),
    ).toHaveLength(1);
  });
});
