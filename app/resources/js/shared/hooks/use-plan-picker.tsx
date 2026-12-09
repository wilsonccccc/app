import { usePage } from "@inertiajs/react";
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import type { ReactNode } from "react";
import type { PlanKey } from "@/shared/types";

type PlanPickerState = {
  open: boolean;
  /** The plan to preselect, when whoever opened it asked for one. */
  plan: PlanKey | null;
  show: (plan?: PlanKey) => void;
  hide: () => void;
};

/** Outside the app shell there is no picker to open, so asking does nothing. */
const inert: PlanPickerState = {
  open: false,
  plan: null,
  show: () => {},
  hide: () => {},
};

const PlanPickerContext = createContext<PlanPickerState>(inert);

const PLAN_KEYS: ReadonlySet<string> = new Set(["pro", "business", "scale"]);

function planFromUrl(url: string): PlanKey | null {
  const requested = new URL(url, "http://local").searchParams.get("upgrade");

  return requested !== null && PLAN_KEYS.has(requested) ? (requested as PlanKey) : null;
}

/**
 * Whether the plan picker is open, for the shell and anything that opens it
 * (the trial countdown, the billing page's plan cards). Kept in shared code
 * so a sidebar component can open a feature's dialog without importing it.
 *
 * `?upgrade=<plan>` in the URL opens it too: that is where /paywall sends
 * the links pointing at it, preselecting the plan they asked for.
 */
export function PlanPickerProvider({ children }: { children: ReactNode }) {
  const { url } = usePage();

  const [state, setState] = useState<{ open: boolean; plan: PlanKey | null }>(() => {
    const plan = planFromUrl(url);

    return { open: plan !== null, plan };
  });

  useEffect(() => {
    const plan = planFromUrl(url);

    if (plan !== null) {
      setState({ open: true, plan });
    }
  }, [url]);

  const show = useCallback((plan?: PlanKey) => {
    setState({ open: true, plan: plan ?? null });
  }, []);

  const hide = useCallback(() => {
    setState((current) => {
      return { ...current, open: false };
    });
  }, []);

  const value = useMemo(() => {
    return { ...state, show, hide };
  }, [state, show, hide]);

  return <PlanPickerContext.Provider value={value}>{children}</PlanPickerContext.Provider>;
}

export function usePlanPicker(): PlanPickerState {
  return useContext(PlanPickerContext);
}
