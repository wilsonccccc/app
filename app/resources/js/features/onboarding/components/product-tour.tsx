import { router, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Popover, PopoverAnchor, PopoverContent } from "@zilfu/ui/popover";
import { XIcon } from "lucide-react";
import { useCallback, useEffect, useId, useRef, useState } from "react";
import type { RefObject } from "react";
import { createPortal } from "react-dom";
import { useSidebar } from "@/components/ui/sidebar";
import { MOBILE_BREAKPOINT } from "@/shared/hooks/use-mobile";
import { useProductTour } from "@/shared/hooks/use-product-tour";
import {
  clearTourProgress,
  loadTourProgress,
  saveTourProgress,
} from "@/shared/lib/product-tour-progress";
import { TOUR_STEPS } from "../tour-steps";
import type { TourStep } from "../tour-steps";

type Point = { x: number; y: number };

type Cursor = Point & { duration: number; visible: boolean };

/**
 * What the open card shows, captured when it opens. The card fades out after
 * the step has already moved on, and must keep saying what it said.
 */
type Card = { element: HTMLElement; step: TourStep; index: number };

// The two axes ease differently, so the cursor travels in a slight arc rather
// than a ruler-straight line: that bend is most of what makes it read as a hand.
const EASE_X = "cubic-bezier(0.65, 0, 0.35, 1)";
const EASE_Y = "cubic-bezier(0.33, 1, 0.68, 1)";

/** A beat before the first move, so the page has landed before anything slides. */
const START_DELAY = 400;

/**
 * What the tour waits out: a dialog or sheet over the app (popovers, the
 * tour's own card among them, don't count), or a page marked as the middle of
 * something, like picking which accounts to import.
 */
const HOLD_SELECTOR = [
  '[role="dialog"][data-state="open"]:not([data-slot="popover-content"])',
  '[role="alertdialog"][data-state="open"]',
  "[data-tour-hold]",
].join(", ");

function findTourElement(id: string): HTMLElement | null {
  return document.querySelector<HTMLElement>(`[data-tour="${id}"]`);
}

/** Where the cursor tip rests on a target: just inside the edge the card opens from. */
function restingPoint(element: HTMLElement, side: TourStep["side"]): Point {
  const rect = element.getBoundingClientRect();

  return side === "bottom"
    ? { x: rect.left + rect.width / 2, y: rect.bottom - 6 }
    : { x: rect.right - 8, y: rect.top + rect.height / 2 };
}

/** Longer trips take longer, within bounds that keep a hop and a crossing both unhurried. */
function travelTime(from: Point, to: Point): number {
  const distance = Math.hypot(to.x - from.x, to.y - from.y);

  return Math.round(Math.min(900, Math.max(450, 350 + distance * 0.6)));
}

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => {
    setTimeout(resolve, ms);
  });
}

function nextFrame(): Promise<void> {
  return new Promise((resolve) => {
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        resolve();
      });
    });
  });
}

/** The element, once the page that renders it has. Null if it never shows up. */
function waitForElement(id: string, timeout = 4000): Promise<HTMLElement | null> {
  return new Promise((resolve) => {
    const found = findTourElement(id);

    if (found) {
      resolve(found);

      return;
    }

    const observer = new MutationObserver(() => {
      const element = findTourElement(id);

      if (element) {
        done(element);
      }
    });

    const timer = setTimeout(() => {
      done(null);
    }, timeout);

    function done(element: HTMLElement | null) {
      observer.disconnect();
      clearTimeout(timer);
      resolve(element);
    }

    observer.observe(document.body, { childList: true, subtree: true });
  });
}

/**
 * Resolves when the visit to `path` settles, landed or failed, so a bad one
 * cannot hang the tour. Other visits finishing meanwhile (the layout's poll)
 * are not it.
 */
function visitFinished(path: string, timeout = 10_000): Promise<void> {
  return new Promise((resolve) => {
    const off = router.on("finish", (event) => {
      if (event.detail.visit.url.pathname === path) {
        done();
      }
    });

    const timer = setTimeout(done, timeout);

    function done() {
      clearTimeout(timer);
      off();
      resolve();
    }
  });
}

function prefersReducedMotion(): boolean {
  return window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ?? false;
}

/**
 * Phone width, read now. `useIsMobile` only knows after its first effect,
 * which runs after the tour's: by then a phone could already have started it.
 */
function isPhoneWidth(): boolean {
  return window.innerWidth < MOBILE_BREAKPOINT;
}

/** Whether something the tour waits out is up, watched only while the tour runs. */
function useHeld(active: boolean): boolean {
  const [open, setOpen] = useState(false);

  useEffect(() => {
    if (!active) {
      return;
    }

    const check = () => {
      setOpen(document.querySelector(HOLD_SELECTOR) !== null);
    };

    check();

    const observer = new MutationObserver(check);

    observer.observe(document.body, {
      subtree: true,
      childList: true,
      attributes: true,
      attributeFilter: ["data-state"],
    });

    return () => {
      observer.disconnect();
    };
  }, [active]);

  return active && open;
}

/**
 * The product tour: a cursor of our own glides from one part of the app to
 * the next and a card beside it says what that part is for. When a step lives
 * on another page, the cursor clicks the real link there first, so the
 * navigation reads as something it did rather than a cut.
 *
 * Nothing is dimmed or blocked: the app stays usable around the card. When a
 * dialog or sheet opens, the tour steps aside until it closes. Opened by
 * pressing the step's own target (Connect, New post, Settings), that is the
 * user doing the step, so the tour carries on from the next one; any other
 * dialog brings the same step back. Leaving a step's page does the same: the
 * tour waits for its target to come back rather than pulling the user there.
 *
 * Not on phones: the sidebar is a sheet there, and the tour doesn't run.
 */
export function ProductTour() {
  const { running, finish } = useProductTour();
  const { auth, trial_offer, plan_picker } = usePage().props;
  const userId = auth.user?.id ?? 0;
  const { isMobile, open: sidebarOpen, setOpen: setSidebarOpen } = useSidebar();

  const [steps, setSteps] = useState<TourStep[] | null>(null);
  const [index, setIndex] = useState(0);
  const [cursor, setCursor] = useState<Cursor | null>(null);
  const [card, setCard] = useState<Card | null>(null);
  const [showCard, setShowCard] = useState(false);
  // The open card's target left the page (the user went elsewhere).
  const [lost, setLost] = useState(false);

  const cursorRef = useRef<Cursor | null>(null);
  const runRef = useRef(0);
  const pressRef = useRef<HTMLDivElement>(null);
  const rippleRef = useRef<HTMLSpanElement>(null);
  const contentRef = useRef<HTMLDivElement>(null);
  const nextRef = useRef<HTMLButtonElement>(null);
  const actedRef = useRef(false);
  // Whether the user's last press, while a card was up, was on its target.
  const pressedRef = useRef(false);
  // Whether this run has shown anything: one that hasn't has nothing to record.
  const shownRef = useRef(false);
  const closingRef = useRef(false);
  // The sidebar was collapsed before the tour opened it, and goes back after.
  const collapsedRef = useRef(false);
  const titleId = useId();

  const held = useHeld(steps !== null);

  // Phones never get the tour, and the two billing dialogs own the screen
  // until they are answered: wait them out.
  const blocked = isMobile || !!trial_offer || plan_picker?.required === true;

  const moveCursor = useCallback((next: Cursor) => {
    cursorRef.current = next;
    setCursor(next);
  }, []);

  const glideTo = useCallback(
    async (to: Point) => {
      const reduceMotion = prefersReducedMotion();

      // First appearance: fade in a short way off and drift onto the target,
      // rather than popping into place or crossing the whole screen.
      if (cursorRef.current === null) {
        moveCursor({ x: to.x + 120, y: to.y + 90, duration: 0, visible: false });
        await nextFrame();
      }

      const from = cursorRef.current ?? to;
      const duration = reduceMotion ? 0 : travelTime(from, to);

      moveCursor({ ...to, duration, visible: true });
      await sleep(duration);
    },
    [moveCursor],
  );

  const press = useCallback(() => {
    if (prefersReducedMotion()) {
      return;
    }

    pressRef.current?.animate?.(
      [{ transform: "scale(1)" }, { transform: "scale(0.8)" }, { transform: "scale(1)" }],
      { duration: 240, easing: "ease-out" },
    );
    rippleRef.current?.animate?.(
      [
        { opacity: 0.45, transform: "scale(0.3)" },
        { opacity: 0, transform: "scale(1.6)" },
      ],
      { duration: 480, easing: "ease-out" },
    );
  }, []);

  const close = useCallback(
    (completed: boolean) => {
      // Once: a double click on Done or the X must not record it twice.
      if (steps === null || closingRef.current) {
        return;
      }

      closingRef.current = true;
      runRef.current++;
      actedRef.current = false;
      clearTourProgress();
      setShowCard(false);

      if (cursorRef.current) {
        moveCursor({ ...cursorRef.current, duration: 0, visible: false });
      }

      if (collapsedRef.current) {
        setSidebarOpen(false);
      }

      // Recorded now rather than after the fade, so the stamp is sent before
      // anything the user clicks next and never cancels it.
      finish(shownRef.current ? { completed, step: index + 1, steps: steps.length } : null);

      // Long enough for the card and cursor to fade before the tour unmounts.
      setTimeout(() => {
        cursorRef.current = null;
        closingRef.current = false;
        shownRef.current = false;
        collapsedRef.current = false;
        setCursor(null);
        setCard(null);
        setSteps(null);
        setIndex(0);
        setLost(false);
      }, 220);
    },
    [finish, index, moveCursor, setSidebarOpen, steps],
  );

  const next = useCallback(() => {
    if (steps !== null && index < steps.length - 1) {
      setIndex(index + 1);
    } else {
      close(true);
    }
  }, [close, index, steps]);

  // Start: settle which steps this user has, from what the shell rendered for
  // them, so permissions are read once — off the sidebar itself.
  useEffect(() => {
    if (!running || blocked || isPhoneWidth() || steps !== null) {
      return;
    }

    if (!sidebarOpen) {
      collapsedRef.current = true;
      setSidebarOpen(true);
    }

    const available = TOUR_STEPS.filter((step) => {
      return findTourElement(step.via ?? step.target) !== null;
    });

    if (available.length > 0) {
      const saved = loadTourProgress(userId);

      const at = saved
        ? available.findIndex((step) => {
            return step.target === saved.step;
          })
        : -1;

      actedRef.current = at >= 0 && saved !== null && saved.acted;
      setSteps(available);
      setIndex(Math.max(at, 0));
    }
  }, [blocked, running, setSidebarOpen, sidebarOpen, steps, userId]);

  // While a card is up, note whether each press lands on its target, so a
  // dialog can tell whether the user opened it from there or from elsewhere.
  useEffect(() => {
    if (!showCard || card === null) {
      return;
    }

    pressedRef.current = false;

    const onPointerDown = (event: Event) => {
      pressedRef.current = card.element.contains(event.target as Node);
    };

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Enter" || event.key === " ") {
        onPointerDown(event);
      }
    };

    document.addEventListener("pointerdown", onPointerDown, true);
    document.addEventListener("keydown", onKeyDown, true);

    return () => {
      document.removeEventListener("pointerdown", onPointerDown, true);
      document.removeEventListener("keydown", onKeyDown, true);
    };
  }, [card, showCard]);

  // A dialog opened from the step's own target is the user doing that step.
  // Declared ahead of the step effect, which hides the card in this same commit.
  useEffect(() => {
    if (held && showCard && card !== null && pressedRef.current) {
      actedRef.current = true;
      saveTourProgress({ user: userId, step: card.step.target, acted: true });
    }
  }, [card, held, showCard, userId]);

  // The open card's target leaving the page (the user went somewhere else, or
  // it re-rendered) would strand the card on nothing.
  useEffect(() => {
    if (!showCard || card === null) {
      return;
    }

    const observer = new MutationObserver(() => {
      if (!card.element.isConnected) {
        setLost(true);
      }
    });

    observer.observe(document.body, { childList: true, subtree: true });

    return () => {
      observer.disconnect();
    };
  }, [card, showCard]);

  // Lost: pick the step back up once its target is on the page again.
  useEffect(() => {
    if (!lost || steps === null) {
      return;
    }

    const target = steps[index].target;

    const check = () => {
      if (findTourElement(target) !== null) {
        setLost(false);
      }
    };

    const observer = new MutationObserver(check);

    observer.observe(document.body, { childList: true, subtree: true });
    check();

    return () => {
      observer.disconnect();
    };
  }, [index, lost, steps]);

  // Each step: hide the card, travel (clicking through to another page when
  // the step lives there), then open the card on the target.
  useEffect(() => {
    if (steps === null || closingRef.current) {
      return;
    }

    if (held || lost || isMobile) {
      // Out of the way until it clears, then back in as on arrival.
      setShowCard(false);

      if (cursorRef.current) {
        moveCursor({ ...cursorRef.current, duration: 0, visible: false });
        cursorRef.current = null;
      }

      return;
    }

    if (actedRef.current) {
      actedRef.current = false;
      next();

      return;
    }

    const step = steps[index];
    const run = ++runRef.current;

    const live = () => {
      return runRef.current === run;
    };

    setShowCard(false);

    void (async () => {
      if (cursorRef.current === null) {
        await sleep(START_DELAY);

        if (!live()) {
          return;
        }
      }

      const link = step.via ? findTourElement(step.via) : null;
      const path = link instanceof HTMLAnchorElement ? new URL(link.href).pathname : null;

      if (link !== null && path !== null && path !== window.location.pathname) {
        await glideTo(restingPoint(link, "right"));

        if (!live()) {
          return;
        }

        press();
        await sleep(160);

        const visited = visitFinished(path);

        link.click();
        await visited;

        if (!live()) {
          return;
        }
      }

      const target = await waitForElement(step.target);

      if (!live()) {
        return;
      }

      if (target === null) {
        // Its page never drew it: move on rather than strand the cursor.
        next();

        return;
      }

      target.scrollIntoView({ block: "nearest" });
      await glideTo(restingPoint(target, step.side));

      if (!live()) {
        return;
      }

      saveTourProgress({ user: userId, step: step.target, acted: false });
      shownRef.current = true;
      setCard({ element: target, step, index });
      setShowCard(true);
    })();

    return () => {
      runRef.current++;
    };
  }, [steps, index, held, lost, isMobile, next, glideTo, moveCursor, press, userId]);

  // A resized window or a scrolled page moves the target; keep the cursor on
  // it, as the card already is. Capture, so inner scrolling areas count too.
  useEffect(() => {
    if (!showCard || card === null) {
      return;
    }

    let frame = 0;

    const onMove = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        moveCursor({ ...restingPoint(card.element, card.step.side), duration: 0, visible: true });
      });
    };

    window.addEventListener("resize", onMove);
    window.addEventListener("scroll", onMove, true);

    return () => {
      cancelAnimationFrame(frame);
      window.removeEventListener("resize", onMove);
      window.removeEventListener("scroll", onMove, true);
    };
  }, [card, moveCursor, showCard]);

  if (steps === null && cursor === null) {
    return null;
  }

  const isLast = card !== null && steps !== null && card.index === steps.length - 1;
  // A card still fading out after the step moved on, or the tour closing,
  // takes no more clicks: a double click must not skip a step.
  const current = card !== null && card.index === index && showCard;

  return (
    <>
      {cursor &&
        createPortal(
          <GhostCursor cursor={cursor} pressRef={pressRef} rippleRef={rippleRef} />,
          document.body,
        )}
      {card && steps && (
        <Popover open={showCard}>
          <PopoverAnchor virtualRef={{ current: card.element }} />
          <PopoverContent
            ref={contentRef}
            side={card.step.side}
            align={card.step.align ?? "center"}
            sideOffset={card.step.side === "bottom" ? 30 : 22}
            collisionPadding={16}
            hideWhenDetached
            aria-labelledby={titleId}
            data-tour-card
            className="w-80 gap-0 p-0"
            onOpenAutoFocus={(event) => {
              event.preventDefault();

              // Only into an empty spot: never out of a field the user is typing in.
              const active = document.activeElement;

              if (active === null || active === document.body) {
                nextRef.current?.focus({ preventScroll: true });
              }
            }}
            onEscapeKeyDown={(event) => {
              // Radix hears Escape anywhere on the page; only one aimed at the
              // card (focus inside it) ends the tour, not clearing a search.
              if (contentRef.current?.contains(event.target as Node)) {
                close(false);
              }
            }}
          >
            <div className="flex items-start gap-3 p-4 pb-3">
              <div className="flex min-w-0 flex-1 flex-col gap-1">
                <h2 id={titleId} className="text-sm font-medium">
                  {card.step.title}
                </h2>
                <p className="text-sm text-muted-foreground">{card.step.body}</p>
              </div>
              <Button
                variant="ghost"
                size="icon-xs"
                aria-label="Close tour"
                className="-mt-0.5 -mr-1.5 text-muted-foreground"
                onClick={() => {
                  close(false);
                }}
              >
                <XIcon />
              </Button>
            </div>
            <div className="flex items-center justify-between gap-3 border-t px-4 py-2.5">
              <span className="text-xs text-muted-foreground tabular-nums">
                {card.index + 1} of {steps.length}
              </span>
              <Button
                ref={nextRef}
                size="sm"
                onClick={() => {
                  if (current) {
                    next();
                  }
                }}
              >
                {isLast ? "Done" : "Next"}
              </Button>
            </div>
          </PopoverContent>
        </Popover>
      )}
    </>
  );
}

function GhostCursor({
  cursor,
  pressRef,
  rippleRef,
}: {
  cursor: Cursor;
  pressRef: RefObject<HTMLDivElement | null>;
  rippleRef: RefObject<HTMLSpanElement | null>;
}) {
  return (
    <div
      aria-hidden
      data-testid="tour-cursor"
      className="pointer-events-none fixed top-0 left-0 z-60"
      style={{
        opacity: cursor.visible ? 1 : 0,
        transform: `translateX(${cursor.x}px)`,
        transition: `transform ${cursor.duration}ms ${EASE_X}, opacity 200ms ease-out`,
      }}
    >
      <div
        style={{
          transform: `translateY(${cursor.y}px)`,
          transition: `transform ${cursor.duration}ms ${EASE_Y}`,
        }}
      >
        <div ref={pressRef} className="relative origin-top-left">
          <span
            ref={rippleRef}
            className="absolute -top-4 -left-4 size-8 rounded-full bg-primary opacity-0"
          />
          <svg
            width="22"
            height="24"
            viewBox="0 0 22 24"
            className="relative -translate-x-0.5 -translate-y-0.5 drop-shadow-md"
          >
            <path
              d="M2 2 L2 19.5 L6.6 15.1 L9.8 22.2 L13 20.8 L9.9 13.8 L16.4 13.8 Z"
              className="fill-primary stroke-white"
              strokeWidth="1.5"
              strokeLinejoin="round"
            />
          </svg>
        </div>
      </div>
    </div>
  );
}
