import { describe, expect, it } from "vitest";
import { isImported } from "./post-import";

describe("isImported", () => {
  it("marks posts stamped with an import timestamp", () => {
    expect(isImported({ metadata: { imported_at: "2026-07-25T15:29:00+00:00" } })).toBe(true);
  });

  it("leaves posts created in Zilfu unmarked", () => {
    expect(isImported({ metadata: null })).toBe(false);
    expect(isImported({ metadata: {} })).toBe(false);
    expect(isImported({ metadata: { platform_id: "abc", permalink: "https://x.test/1" } })).toBe(
      false,
    );
  });
});
