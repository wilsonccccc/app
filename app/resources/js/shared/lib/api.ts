import { ofetch } from "ofetch";

export const $fetch = ofetch.create({
  headers: {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  },
  onRequest({ options }) {
    const method = (options.method ?? "GET").toUpperCase();

    if (method !== "GET" && method !== "HEAD") {
      const xsrf = document.cookie
        .split("; ")
        .find((c) => {
          return c.startsWith("XSRF-TOKEN=");
        })
        ?.split("=")[1];

      if (xsrf) {
        (options.headers as Headers).set("X-XSRF-TOKEN", decodeURIComponent(xsrf));
      }
    }
  },
});
