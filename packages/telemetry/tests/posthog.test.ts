import { beforeEach, describe, expect, it, vi } from "vitest";
import { createPostHogTracker } from "../src/posthog";

const client = vi.hoisted(() => {
  return {
    init: vi.fn(),
    capture: vi.fn(),
    register: vi.fn(),
    identify: vi.fn(),
    reset: vi.fn(),
    get_property: vi.fn(),
    opt_in_capturing: vi.fn(),
    opt_out_capturing: vi.fn(),
  };
});

vi.mock("posthog-js", () => {
  return { default: client };
});

const config = {
  surface: "app" as const,
  posthog: { key: "ph_test", apiHost: "https://ph.example.com", uiHost: "https://eu.posthog.com" },
};

beforeEach(() => {
  vi.clearAllMocks();
});

describe("PostHog", () => {
  it("applies withdrawal synchronously once the SDK is loaded", async () => {
    const tracker = createPostHogTracker(config);

    await tracker.applyConsent(true);
    const withdrawing = tracker.applyConsent(false);

    expect(client.opt_out_capturing).toHaveBeenCalledOnce();
    await withdrawing;
  });

  it("initializes once and keeps automatic pageviews disabled", async () => {
    const tracker = createPostHogTracker(config, "zilfu.app");

    await tracker.applyConsent(false);
    await tracker.capture("post_created", { platform: "threads" });

    expect(client.init).toHaveBeenCalledOnce();
    expect(client.init).toHaveBeenCalledWith(
      "ph_test",
      expect.objectContaining({
        capture_pageview: false,
        capture_pageleave: true,
        cookieless_mode: "on_reject",
        cross_subdomain_cookie: true,
      }),
    );
    expect(client.opt_out_capturing).toHaveBeenCalledOnce();
    expect(client.identify).not.toHaveBeenCalled();
    expect(client.capture).toHaveBeenCalledWith("post_created", {
      platform: "threads",
      surface: "app",
    });
  });

  it("uses current identity when consent is granted after an Inertia login", async () => {
    const tracker = createPostHogTracker(config);

    await tracker.applyConsent(false);
    await tracker.identify({ id: "42", email: "user@example.com" });
    expect(client.identify).not.toHaveBeenCalled();

    await tracker.applyConsent(true);
    expect(client.identify).toHaveBeenCalledExactlyOnceWith("42", {
      email: "user@example.com",
      name: undefined,
    });
    await tracker.identify(null);
    expect(client.reset).toHaveBeenCalledOnce();
  });

  it("does not identify after consent is withdrawn while the SDK is loading", async () => {
    const tracker = createPostHogTracker({ ...config, user: { id: "42" } });
    const granting = tracker.applyConsent(true);
    const withdrawing = tracker.applyConsent(false);

    await Promise.all([granting, withdrawing]);

    expect(client.opt_in_capturing).not.toHaveBeenCalled();
    expect(client.identify).not.toHaveBeenCalled();
    expect(client.opt_out_capturing).toHaveBeenCalledOnce();
  });

  it("resets an identity persisted across a full-page logout", async () => {
    client.get_property.mockReturnValueOnce("42");
    const tracker = createPostHogTracker({ ...config, user: null });

    await tracker.applyConsent(true);

    expect(client.reset).toHaveBeenCalledOnce();
  });

  it("does not reset the shared visitor identity on landing", async () => {
    const tracker = createPostHogTracker({ ...config, surface: "landing" });

    await tracker.applyConsent(true);

    expect(client.reset).not.toHaveBeenCalled();
    expect(client.identify).not.toHaveBeenCalled();
  });

  it.each([
    { ...config, disabled: true },
    { ...config, posthog: undefined },
  ])("does not initialize or capture when disabled or unconfigured", async (options) => {
    const tracker = createPostHogTracker(options);

    await tracker.applyConsent(true);
    await tracker.capture("post_created");
    await tracker.identify({ id: "42" });

    expect(client.init).not.toHaveBeenCalled();
    expect(client.capture).not.toHaveBeenCalled();
    expect(client.identify).not.toHaveBeenCalled();
  });
});
