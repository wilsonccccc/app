import * as Sentry from "@sentry/react";

/**
 * Survive DOM mutations React did not make.
 *
 * Browser page translation (Chrome's built-in "translate this page" is the
 * usual one) rewrites text nodes in place, wrapping them in its own elements.
 * React keeps pointing at the node it rendered, so the next unmount calls
 * `removeChild` for a node that now lives somewhere else and the DOM throws
 * NotFoundError. The throw happens inside React's commit phase, which means it
 * escapes to the nearest error boundary and blanks whatever that boundary
 * covers.
 *
 * Making the mismatch a no-op is safe: React only ever removes nodes it
 * believes it owns, and a node whose parent has changed is already out of the
 * tree React is reconciling. Nothing is left behind that React still tracks.
 */

/** Reported at most once per page load — one signal is enough, and translation retriggers constantly. */
let reported = false;
let installed = false;

function reportOnce(operation: string): void {
  if (reported) {
    return;
  }

  reported = true;
  Sentry.captureMessage(
    `DOM mutated outside React (${operation}) — page translation or an extension`,
    "warning",
  );
}

export function installDomGuards(): void {
  if (installed) {
    return;
  }

  installed = true;

  const nativeRemoveChild = Node.prototype.removeChild;
  const nativeInsertBefore = Node.prototype.insertBefore;

  Node.prototype.removeChild = function removeChild<T extends Node>(this: Node, child: T): T {
    if (child.parentNode !== this) {
      reportOnce("removeChild");

      return child;
    }

    return nativeRemoveChild.call(this, child) as T;
  };

  Node.prototype.insertBefore = function insertBefore<T extends Node>(
    this: Node,
    node: T,
    reference: Node | null,
  ): T {
    // A reference node that has drifted elsewhere costs us the position, not
    // the content: append so the node still renders, at the end of the parent.
    if (reference !== null && reference.parentNode !== this) {
      reportOnce("insertBefore");

      return this.appendChild(node);
    }

    return nativeInsertBefore.call(this, node, reference) as T;
  };
}
