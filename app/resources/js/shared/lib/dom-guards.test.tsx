// @vitest-environment jsdom
import { render } from "@testing-library/react";
import { act, useState } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";

const captureMessage = vi.fn();

vi.mock("@sentry/react", () => {
  return {
    captureMessage: (...args: unknown[]) => {
      return captureMessage(...args);
    },
  };
});

const nativeRemoveChild = Node.prototype.removeChild;
const nativeInsertBefore = Node.prototype.insertBefore;

/** Fresh module state (installed/reported flags) and unpatched prototypes per test. */
async function install() {
  vi.resetModules();
  const { installDomGuards } = await import("./dom-guards");

  installDomGuards();
}

afterEach(() => {
  Node.prototype.removeChild = nativeRemoveChild;
  Node.prototype.insertBefore = nativeInsertBefore;
  captureMessage.mockClear();
});

describe("installDomGuards", () => {
  it("swallows a removeChild whose node has drifted to another parent", async () => {
    const parent = document.createElement("div");
    const stranger = document.createElement("div");
    const child = document.createTextNode("translated");

    stranger.appendChild(child);

    expect(() => {
      return nativeRemoveChild.call(parent, child);
    }).toThrow();

    await install();

    expect(parent.removeChild(child)).toBe(child);
    expect(child.parentNode).toBe(stranger);
    expect(captureMessage).toHaveBeenCalledTimes(1);
  });

  it("still removes a node that really is a child", async () => {
    await install();

    const parent = document.createElement("div");
    const child = document.createElement("span");

    parent.appendChild(child);

    expect(parent.removeChild(child)).toBe(child);
    expect(parent.childNodes).toHaveLength(0);
    expect(captureMessage).not.toHaveBeenCalled();
  });

  it("appends when the insertBefore reference has drifted, rather than throwing", async () => {
    await install();

    const parent = document.createElement("div");
    const existing = document.createElement("span");

    parent.appendChild(existing);

    const reference = document.createElement("span");

    document.createElement("div").appendChild(reference);

    const inserted = document.createElement("b");

    expect(parent.insertBefore(inserted, reference)).toBe(inserted);
    expect(parent.childNodes[1]).toBe(inserted);
    expect(captureMessage).toHaveBeenCalledTimes(1);
  });

  it("keeps ordering on a normal insertBefore, and appends on a null reference", async () => {
    await install();

    const parent = document.createElement("div");
    const last = document.createElement("span");

    parent.appendChild(last);

    const first = document.createElement("b");

    parent.insertBefore(first, last);
    parent.insertBefore(document.createElement("i"), null);

    expect(
      Array.from(parent.childNodes).map((n) => {
        return n.nodeName;
      }),
    ).toEqual(["B", "SPAN", "I"]);
    expect(captureMessage).not.toHaveBeenCalled();
  });

  it("reports once per page load, however many mismatches follow", async () => {
    await install();

    const parent = document.createElement("div");
    const orphan = document.createElement("span");
    const reference = document.createElement("span");

    document.createElement("div").appendChild(reference);

    parent.removeChild(orphan);
    parent.removeChild(orphan);
    parent.insertBefore(document.createElement("b"), reference);

    expect(captureMessage).toHaveBeenCalledTimes(1);
  });

  it("installs only once, so a second call cannot stack patches", async () => {
    vi.resetModules();
    const { installDomGuards } = await import("./dom-guards");

    installDomGuards();
    const patched = Node.prototype.removeChild;

    installDomGuards();

    expect(Node.prototype.removeChild).toBe(patched);
  });
});

/**
 * A text node React will later remove on its own, beside a sibling so React
 * removes the text itself rather than its parent — the shape the translator
 * breaks. (The original reproduction used the Radix select's portalled value
 * text; that component is gone, the browser behaviour is not.)
 */
let hide: () => void = () => {};

function Translatable() {
  const [shown, setShown] = useState(true);

  hide = () => {
    return setShown(false);
  };

  return (
    <div data-testid="translatable">
      {shown && "Alpha"}
      <b />
    </div>
  );
}

function renderTranslatable() {
  return render(<Translatable />);
}

describe("the translator crash the guards exist for", () => {
  /** What Chrome's translator does: swap the text node for its own wrapper. */
  function translate(container: HTMLElement) {
    const value = container.querySelector("[data-testid=translatable]");
    const text = value?.firstChild ?? null;

    if (value === null || text === null) {
      throw new Error("Expected the text node React rendered.");
    }

    expect(text.nodeType).toBe(Node.TEXT_NODE);

    const font = document.createElement("font");

    nativeInsertBefore.call(value, font, text);
    font.appendChild(text);
  }

  it("crashes when React removes the translated text without the guards", async () => {
    const { container } = renderTranslatable();

    translate(container);

    expect(() => {
      return act(() => {
        return hide();
      });
    }).toThrow(/not a child of this node/);
  });

  it("survives the same removal with the guards installed", async () => {
    vi.resetModules();
    const { installDomGuards } = await import("./dom-guards");

    installDomGuards();

    const { container } = renderTranslatable();

    translate(container);

    expect(() => {
      return act(() => {
        return hide();
      });
    }).not.toThrow();
  });
});
