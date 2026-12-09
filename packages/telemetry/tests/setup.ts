import { cleanup } from "@testing-library/react";
import { afterEach, vi } from "vitest";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
  for (const entry of document.cookie.split(";")) {
    const name = entry.trim().split("=")[0];

    for (const domain of ["", "; Domain=app.zilfu.app", "; Domain=zilfu.app"]) {
      document.cookie = `${name}=; Path=/; Max-Age=0${domain}`;
    }
  }

  window.localStorage.clear();
});
