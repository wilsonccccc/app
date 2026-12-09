import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { renderToString } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { ConsentManager } from "../src/react";
import { createTelemetry } from "../src/telemetry";

describe("shared consent UI", () => {
  it("keeps necessary cookies enabled and discards unsaved choices on Escape", async () => {
    const telemetry = createTelemetry({ surface: "landing" });
    const user = userEvent.setup();

    render(<ConsentManager telemetry={telemetry} privacyUrl="/privacy" />);
    await user.click(screen.getByRole("button", { name: "Customize" }));

    const necessary = screen.getByRole("switch", {
      name: "Strictly necessary",
    }) as HTMLButtonElement;

    expect(necessary.disabled).toBe(true);
    expect(necessary.getAttribute("aria-checked")).toBe("true");
    await user.click(screen.getByRole("switch", { name: "Analytics" }));
    await user.keyboard("{Escape}");
    expect(telemetry.getSnapshot().consent).toBeNull();
    await user.click(screen.getByRole("button", { name: "Customize" }));
    expect(screen.getByRole("switch", { name: "Analytics" }).getAttribute("aria-checked")).toBe(
      "false",
    );
  });

  it("renders safely on the server without touching the browser", () => {
    vi.stubGlobal("window", undefined);

    try {
      const telemetry = createTelemetry({ surface: "landing" });

      expect(renderToString(<ConsentManager telemetry={telemetry} privacyUrl="/privacy" />)).toBe(
        "",
      );
    } finally {
      vi.unstubAllGlobals();
    }
  });

  it("lets visitors reject, reopen settings, and save category choices", () => {
    const telemetry = createTelemetry({ surface: "landing" });

    render(<ConsentManager telemetry={telemetry} privacyUrl="/privacy" />);
    expect(screen.getByRole("region", { name: "Cookie consent" })).toBeDefined();
    fireEvent.click(screen.getByRole("button", { name: "Reject" }));
    expect(screen.queryByRole("region", { name: "Cookie consent" })).toBeNull();

    act(() => {
      telemetry.openSettings();
    });
    expect(screen.getByRole("dialog", { name: "Cookie & Privacy Settings" })).toBeDefined();
    fireEvent.click(screen.getByRole("switch", { name: "Analytics" }));
    fireEvent.click(screen.getByRole("button", { name: "Save preferences" }));
    expect(telemetry.getSnapshot().consent).toEqual({ analytics: true });
    expect(screen.queryByRole("dialog")).toBeNull();
  });

  it("returns keyboard focus to Customize when settings are dismissed before choosing", async () => {
    const telemetry = createTelemetry({ surface: "landing" });
    const user = userEvent.setup();

    render(<ConsentManager telemetry={telemetry} privacyUrl="/privacy" />);
    await user.click(screen.getByRole("button", { name: "Customize" }));
    await user.click(screen.getByRole("button", { name: "Close" }));
    expect(screen.getByRole("region", { name: "Cookie consent" })).toBeDefined();
    await waitFor(() => {
      expect(document.activeElement).toBe(screen.getByRole("button", { name: "Customize" }));
    });
    expect(telemetry.getSnapshot().consent).toBeNull();
  });
});
