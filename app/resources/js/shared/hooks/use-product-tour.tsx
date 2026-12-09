import { router, usePage } from "@inertiajs/react";
import { createContext, useCallback, useContext, useMemo, useState } from "react";
import type { ReactNode } from "react";

export type ProductTourResult = {
  completed: boolean;
  /** The step it was closed on, 1-based. */
  step: number;
  steps: number;
};

type ProductTourState = {
  running: boolean;
  start: () => void;
  /** Null when the run ended before showing anything: nothing to record, it is still owed. */
  finish: (result: ProductTourResult | null) => void;
};

/** Outside the app shell there is no tour to run, so asking does nothing. */
const inert: ProductTourState = {
  running: false,
  start: () => {},
  finish: () => {},
};

const ProductTourContext = createContext<ProductTourState>(inert);

/**
 * Whether the product tour is running, for the shell that draws it and the
 * user menu that replays it. Kept in shared code so the sidebar can start a
 * feature's tour without importing it.
 *
 * It runs on its own once, the first time the server says it is owed; only
 * that run's close is recorded. A replay is local and leaves no trace.
 */
export function ProductTourProvider({ children }: { children: ReactNode }) {
  const { product_tour: owed, impersonating } = usePage().props;
  const [closed, setClosed] = useState(false);
  const [replaying, setReplaying] = useState(false);

  // An admin looking through a new user's eyes must not use up their tour.
  const firstRun = owed && !impersonating && !closed;
  const running = firstRun || replaying;

  const start = useCallback(() => {
    setReplaying(true);
  }, []);

  const finish = useCallback(
    (result: ProductTourResult | null) => {
      setReplaying(false);
      setClosed(true);

      if (firstRun && result !== null) {
        router.post("/tour/seen", result, { preserveScroll: true, preserveState: true });
      }
    },
    [firstRun],
  );

  const value = useMemo(() => {
    return { running, start, finish };
  }, [running, start, finish]);

  return <ProductTourContext.Provider value={value}>{children}</ProductTourContext.Provider>;
}

export function useProductTour(): ProductTourState {
  return useContext(ProductTourContext);
}
