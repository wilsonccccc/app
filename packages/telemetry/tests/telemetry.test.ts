import { afterEach, describe, expect, it, vi } from "vitest";
import { writeStoredConsent } from "../src/consent";
import { createTelemetry } from "../src/telemetry";
import type { Telemetry } from "../src/telemetry";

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

const controllers: Telemetry[] = [];

function create(options = {}) {
  const telemetry = createTelemetry({ surface: "landing", ...options });

  controllers.push(telemetry);

  return telemetry;
}

afterEach(() => {
  controllers.splice(0).forEach((telemetry) => {
    telemetry.stop();
  });
  vi.clearAllMocks();
});

describe("telemetry lifecycle", () => {
  it("distinguishes a pending choice from an explicit rejection", () => {
    const telemetry = create();

    telemetry.start();
    expect(telemetry.getSnapshot().consent).toBeNull();
    telemetry.setConsent({ analytics: false });
    expect(telemetry.getSnapshot().consent).toEqual({ analytics: false });
  });

  it("disables tracking while impersonating", async () => {
    writeStoredConsent({ analytics: true });

    const telemetry = create({
      disabled: true,
      posthog: {
        key: "ph_test",
        apiHost: "https://ph.example.com",
        uiHost: "https://eu.posthog.com",
      },
    });

    telemetry.pageview(window.location.href);
    telemetry.capture("signed_up");
    await new Promise((resolve) => {
      setTimeout(resolve, 0);
    });
    expect(client.init).not.toHaveBeenCalled();
  });

  it("refreshes consent changed on another host when the tab gains focus", () => {
    const telemetry = create({ cookieDomain: "zilfu.app" });

    telemetry.setConsent({ analytics: true });
    writeStoredConsent({ analytics: false }, "zilfu.app");
    window.dispatchEvent(new Event("focus"));

    expect(telemetry.getSnapshot().consent?.analytics).toBe(false);
  });

  it("deduplicates router pageviews, but counts a revisit after navigation", async () => {
    const telemetry = create({
      posthog: {
        key: "ph_test",
        apiHost: "https://ph.example.com",
        uiHost: "https://eu.posthog.com",
      },
    });

    telemetry.pageview("https://app.zilfu.app/");
    telemetry.pageview("https://app.zilfu.app/");
    telemetry.pageview("https://app.zilfu.app/pricing");
    telemetry.pageview("https://app.zilfu.app/");
    await vi.waitFor(() => {
      expect(client.capture).toHaveBeenCalledTimes(3);
    });
  });
});
