// @vitest-environment jsdom

import { createTelemetry } from "@zilfu/telemetry";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

vi.mock("@zilfu/telemetry", () => {
  return { createTelemetry: vi.fn() };
});

beforeEach(() => {
  // The page's settings are read once, when the module loads.
  vi.resetModules();
});

afterEach(() => {
  vi.unstubAllGlobals();
  vi.clearAllMocks();
});

it("sends analytics to the project and host the server sets", async () => {
  vi.stubGlobal("__ZILFU_TELEMETRY__", {
    posthogKey: "phc_key",
    posthogHost: "https://ph.example",
    cookieDomain: "example",
  });

  const { asksForConsent } = await import("./telemetry");

  expect(createTelemetry).toHaveBeenCalledWith(
    expect.objectContaining({
      cookieDomain: "example",
      posthog: expect.objectContaining({ key: "phc_key", apiHost: "https://ph.example" }),
    }),
  );
  expect(asksForConsent).toBe(true);
});

it("sets up no analytics and asks for no consent without a key", async () => {
  vi.stubGlobal("__ZILFU_TELEMETRY__", {
    posthogKey: null,
    posthogHost: "https://ph.example",
    cookieDomain: null,
  });

  const { asksForConsent } = await import("./telemetry");

  expect(createTelemetry).toHaveBeenCalledWith(
    expect.objectContaining({ cookieDomain: undefined, posthog: undefined }),
  );
  expect(asksForConsent).toBe(false);
});
