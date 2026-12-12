import { ofetch } from "ofetch";

/**
 * The CSRF token Laravel left in a cookie, for a request that has to carry it
 * in a header. Undefined before the first response has set it.
 */
export function xsrfToken(): string | undefined {
  const xsrf = document.cookie
    .split("; ")
    .find((c) => {
      return c.startsWith("XSRF-TOKEN=");
    })
    ?.split("=")[1];

  return xsrf ? decodeURIComponent(xsrf) : undefined;
}

export const $fetch = ofetch.create({
  headers: {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  },
  onRequest({ options }) {
    const method = (options.method ?? "GET").toUpperCase();

    if (method !== "GET" && method !== "HEAD") {
      const xsrf = xsrfToken();

      if (xsrf) {
        (options.headers as Headers).set("X-XSRF-TOKEN", xsrf);
      }
    }
  },
});
