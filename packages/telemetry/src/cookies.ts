import type { ConsentCategory } from "./types";

/** Ignore the production cookie domain on localhost, previews, and unrelated hosts. */
export function resolveCookieDomain(domain?: string): string | undefined {
  const normalized = domain?.replace(/^\./, "");
  const host = window.location.hostname;

  return normalized && (host === normalized || host.endsWith(`.${normalized}`))
    ? normalized
    : undefined;
}

export function expireCookie(name: string, domain?: string): void {
  const suffix = domain ? `; Domain=${domain}` : "";

  document.cookie = `${name}=; Path=/; Max-Age=0; SameSite=Lax${suffix}`;
}

export function purgeVendorStorage(categories: ConsentCategory[], cookieDomain?: string): void {
  if (!categories.includes("analytics")) {
    return;
  }

  const prefixes = ["ph_", "__ph"];

  const domains = new Set([undefined, window.location.hostname, cookieDomain]);

  for (const entry of document.cookie.split(";")) {
    const name = entry.trim().split("=")[0];

    if (
      name &&
      prefixes.some((prefix) => {
        return name.startsWith(prefix);
      })
    ) {
      for (const domain of domains) {
        expireCookie(name, domain);
      }
    }
  }

  try {
    for (let index = window.localStorage.length - 1; index >= 0; index--) {
      const key = window.localStorage.key(index);

      if (key && (key.startsWith("ph_") || key.startsWith("__ph"))) {
        window.localStorage.removeItem(key);
      }
    }
  } catch {
    // Analytics must remain optional when browser storage is unavailable.
  }
}
