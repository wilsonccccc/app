import manifest from "../consent.json";
import { expireCookie } from "./cookies";
import type { ConsentState } from "./types";

export const consentManifest = manifest;

interface StoredConsent extends ConsentState {
  v: number;
  ts: number;
}

function parse(value: string): StoredConsent | null {
  try {
    const data: unknown = JSON.parse(decodeURIComponent(value));

    if (
      typeof data !== "object" ||
      data === null ||
      !("v" in data) ||
      data.v !== manifest.version ||
      !("analytics" in data) ||
      typeof data.analytics !== "boolean" ||
      !("ts" in data) ||
      typeof data.ts !== "number" ||
      !Number.isFinite(data.ts) ||
      data.ts + manifest.maxAgeSeconds * 1000 <= Date.now()
    ) {
      return null;
    }

    return { v: data.v, analytics: data.analytics, ts: data.ts };
  } catch {
    return null;
  }
}

/** Read all same-name cookies during the host-only → domain-cookie migration. */
export function readStoredConsent(): StoredConsent | null {
  const entries = document.cookie.split(";").map((entry) => {
    return entry.trim();
  });

  const values = entries.filter((entry) => {
    return entry.startsWith(`${manifest.cookieName}=`);
  });

  const choices = values.map((entry) => {
    return parse(entry.slice(manifest.cookieName.length + 1));
  });

  // A malformed or stale duplicate must not revive an older permission.
  if (
    choices.length === 0 ||
    choices.some((choice) => {
      return choice === null;
    })
  ) {
    return null;
  }

  return choices.reduce<StoredConsent | null>((latest, choice) => {
    if (latest && choice && latest.ts === choice.ts) {
      return {
        v: latest.v,
        ts: latest.ts,
        analytics: latest.analytics && choice.analytics,
      };
    }

    return choice && (!latest || choice.ts > latest.ts) ? choice : latest;
  }, null);
}

export function writeStoredConsent(
  consent: ConsentState,
  cookieDomain?: string,
  timestamp = Date.now(),
): void {
  const payload = JSON.stringify({
    v: manifest.version,
    analytics: consent.analytics,
    ts: timestamp,
  });

  const domain = cookieDomain ? `; Domain=${cookieDomain}` : "";
  const secure = window.location.protocol === "https:" ? "; Secure" : "";
  const expires = new Date(timestamp + manifest.maxAgeSeconds * 1000).toUTCString();

  // Remove legacy host-only cookies before installing the shared cookie.
  if (cookieDomain) {
    expireCookie(manifest.cookieName);
    if (window.location.hostname !== cookieDomain) {
      expireCookie(manifest.cookieName, window.location.hostname);
    }
  }

  document.cookie = `${manifest.cookieName}=${encodeURIComponent(payload)}; Path=/; Expires=${expires}; SameSite=Lax${domain}${secure}`;
}
