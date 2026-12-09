import { describe, expect, it } from "vitest";
import { pageWindow } from "./pagination";

describe("pageWindow", () => {
  it("draws every page while they all fit", () => {
    expect(pageWindow(1, 3)).toEqual([1, 2, 3]);
  });

  // A 90-day range on a daily poster is dozens of pages; drawing them all wraps
  // the card and buries the one the reader is on.
  it("keeps the current page's neighbours and both ends, gapping the rest", () => {
    expect(pageWindow(7, 20)).toEqual([1, null, 6, 7, 8, null, 20]);
  });

  it("gaps only where pages are actually skipped", () => {
    expect(pageWindow(2, 5)).toEqual([1, 2, 3, null, 5]);
    expect(pageWindow(5, 5)).toEqual([1, null, 4, 5]);
  });

  it("draws nothing when there is nothing to page through", () => {
    expect(pageWindow(1, 0)).toEqual([]);
  });
});
