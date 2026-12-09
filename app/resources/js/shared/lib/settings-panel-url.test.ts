import { describe, expect, it } from "vitest";
import {
  closeSettingsPanelUrl,
  isSettingsPanelOpen,
  openSettingsPanelUrl,
  settingsPanelSection,
  settingsPanelSectionUrl,
} from "./settings-panel-url";

describe("settings panel URLs", () => {
  it("opens from the current page without dropping its query or hash", () => {
    expect(openSettingsPanelUrl("/posts?tab=all#calendar")).toBe(
      "/posts?tab=all&panel=settings#calendar",
    );
  });

  it("replaces another panel value", () => {
    expect(openSettingsPanelUrl("/analytics?panel=share&range=30d")).toBe(
      "/analytics?panel=settings&range=30d",
    );
  });

  it("closes without dropping the page's other state", () => {
    expect(closeSettingsPanelUrl("/posts?tab=all&panel=settings&settings=webhooks#calendar")).toBe(
      "/posts?tab=all#calendar",
    );
  });

  it("recognizes a shared URL that should reopen the panel", () => {
    expect(isSettingsPanelOpen("/posts?tab=all&panel=settings")).toBe(true);
    expect(isSettingsPanelOpen("/posts?tab=all")).toBe(false);
  });

  it("deep-links to a selected settings section", () => {
    expect(settingsPanelSectionUrl("/posts?tab=all", "webhooks")).toBe(
      "/posts?tab=all&panel=settings&settings=webhooks",
    );
    expect(settingsPanelSection("/posts?panel=settings&settings=webhooks")).toBe("webhooks");
  });

  it("falls back to accounts for an unknown or retired section", () => {
    expect(settingsPanelSection("/posts?panel=settings&settings=unknown")).toBe("accounts");
    expect(settingsPanelSection("/posts?panel=settings&settings=general")).toBe("accounts");
  });
});
