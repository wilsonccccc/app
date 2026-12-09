import "@testing-library/jest-dom/vitest";
import { cleanup } from "@testing-library/react";
import { afterEach } from "vitest";

// Unmount rendered components between tests (globals are off, so RTL can't
// auto-register this). No-op for node-environment unit tests.
afterEach(() => {
  cleanup();
});

// jsdom ships no ResizeObserver, and Radix measures its trigger in a layout
// effect that can still fire after RTL has torn the tree down — an unhandled
// ReferenceError that reddens the run while every test passes. Nothing here
// asserts on resizing, so an inert stub is enough. Skipped under the node
// environment, which has no DOM to observe.
const globals = globalThis as Record<string, unknown>;

if (typeof window !== "undefined" && globals.ResizeObserver === undefined) {
  globals.ResizeObserver = class {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
  };
}

// jsdom has no scrollIntoView, and cmdk calls it to keep the highlighted
// option in view — which every dropdown in the app (the shared Select) is
// built on. A no-op is enough: nothing asserts on scrolling.
if (typeof window !== "undefined" && typeof Element.prototype.scrollIntoView !== "function") {
  Element.prototype.scrollIntoView = () => {};
}
