import { describe, expect, it, vi } from "vitest";
import { consentManifest, readStoredConsent, writeStoredConsent } from "../src/consent";
import { purgeVendorStorage, resolveCookieDomain } from "../src/cookies";

function cookie(consent: unknown, domain = "", name = consentManifest.cookieName) {
  document.cookie = `${name}=${encodeURIComponent(JSON.stringify(consent))}; Path=/${domain ? `; Domain=${domain}` : ""}`;
}

describe("consent persistence", () => {
  it.each([null, [], {}, { v: 2, analytics: true, ts: 1 }, { v: 3, analytics: "true", ts: 1 }])(
    "rejects invalid or stale choices: %j",
    (value) => {
      cookie(value);

      expect(readStoredConsent()).toBeNull();
    },
  );

  it("keeps version 3 choices saved before the marketing category was retired", () => {
    cookie({ v: 3, analytics: true, marketing: true, ts: Date.now() });

    expect(readStoredConsent()).toMatchObject({ analytics: true });
  });

  it("preserves a rejection as a valid choice", () => {
    writeStoredConsent({ analytics: false });

    expect(readStoredConsent()).toMatchObject({ v: consentManifest.version, analytics: false });
  });

  it("migrates a host-only choice to the shared domain without changing its timestamp", () => {
    const timestamp = Date.now() - 1000;

    cookie({ v: 3, analytics: true, ts: timestamp });
    const stored = readStoredConsent()!;

    writeStoredConsent(stored, "zilfu.app", stored.ts);

    expect(document.cookie.match(/cookie_consent=/g)).toHaveLength(1);
    expect(readStoredConsent()?.ts).toBe(timestamp);
    // A shared cookie survives expiration of the current host's cookie.
    document.cookie = "cookie_consent=; Path=/; Max-Age=0";
    expect(readStoredConsent()?.analytics).toBe(true);
  });

  it("uses the latest choice when an old host-only cookie shadows the shared one", () => {
    const timestamp = Date.now() - 1000;

    cookie({ v: 3, analytics: true, ts: timestamp });
    cookie({ v: 3, analytics: false, ts: timestamp + 100 }, "zilfu.app");

    expect(readStoredConsent()).toMatchObject({ analytics: false });
  });

  it("fails closed when a stale duplicate exists", () => {
    cookie({ v: 2, analytics: true, ts: 100 });
    cookie({ v: 3, analytics: true, ts: Date.now() }, "zilfu.app");

    expect(readStoredConsent()).toBeNull();
  });

  it("prefers rejection when conflicting duplicate cookies have the same timestamp", () => {
    const timestamp = Date.now();

    cookie({ v: 3, analytics: true, ts: timestamp });
    cookie({ v: 3, analytics: false, ts: timestamp }, "zilfu.app");

    expect(readStoredConsent()).toMatchObject({ analytics: false });
  });

  it("preserves the original expiry when migrating or rewriting a shared choice", () => {
    const timestamp = Date.now() - (consentManifest.maxAgeSeconds - 60) * 1000;
    const expires = new Date(timestamp + consentManifest.maxAgeSeconds * 1000).toUTCString();
    const setter = vi.spyOn(document, "cookie", "set");

    cookie({ v: 3, analytics: true, ts: timestamp });
    const stored = readStoredConsent()!;

    writeStoredConsent(stored, "zilfu.app", stored.ts);
    expect(setter).toHaveBeenLastCalledWith(expect.stringContaining(`; Expires=${expires};`));

    vi.spyOn(Date, "now").mockReturnValue(Date.now() + 30_000);
    writeStoredConsent(stored, "zilfu.app", stored.ts);
    expect(setter).toHaveBeenLastCalledWith(expect.stringContaining(`; Expires=${expires};`));
  });

  it("rejects an expired choice even if its cookie is still present", () => {
    const timestamp = Date.now();

    cookie({ v: 3, analytics: true, ts: timestamp });
    vi.spyOn(Date, "now").mockReturnValue(timestamp + consentManifest.maxAgeSeconds * 1000 - 1);
    expect(readStoredConsent()?.analytics).toBe(true);

    vi.spyOn(Date, "now").mockReturnValue(timestamp + consentManifest.maxAgeSeconds * 1000);
    expect(readStoredConsent()).toBeNull();
  });

  it("only applies a configured domain to its own hosts", () => {
    expect(resolveCookieDomain(".zilfu.app")).toBe("zilfu.app");
    expect(resolveCookieDomain("other.app")).toBeUndefined();
  });

  it("purges parent-domain vendor cookies and local analytics storage", () => {
    cookie("identifier", "zilfu.app", "ph_project");
    window.localStorage.setItem("ph_project", "identifier");
    window.localStorage.setItem("theme", "dark");
    writeStoredConsent({ analytics: false }, "zilfu.app");

    purgeVendorStorage(["analytics"], "zilfu.app");

    expect(document.cookie).not.toContain("ph_project=");
    expect(window.localStorage.getItem("ph_project")).toBeNull();
    expect(window.localStorage.getItem("theme")).toBe("dark");
    expect(readStoredConsent()).not.toBeNull();
  });

  it("tolerates unavailable local storage", () => {
    vi.spyOn(Storage.prototype, "length", "get").mockImplementation(() => {
      throw new Error("blocked");
    });

    expect(() => {
      purgeVendorStorage(["analytics"]);
    }).not.toThrow();
  });
});
