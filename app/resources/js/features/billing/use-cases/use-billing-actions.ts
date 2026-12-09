import { router } from "@inertiajs/react";
import { useState } from "react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import { $fetch } from "@/shared/lib/api";
import type { PlanKey } from "@/shared/types";
import { labelOf } from "../domain/plans";
import type { SubscriptionInfo } from "../types";

function extractMessage(error: unknown): string {
  const data = (error as { data?: { message?: string } } | null)?.data;

  if (data?.message) {
    return data.message;
  }

  if (error instanceof Error && error.message) {
    return error.message;
  }

  return "Something went wrong.";
}

/**
 * Billing mutations go through JSON endpoints (Stripe redirects), not Inertia —
 * loading is keyed per action ("checkout:pro", "swap:...", "portal", "cancel", "resume").
 */
export function useBillingActions(subscription: SubscriptionInfo) {
  const { confirm } = useConfirmation();
  const [loading, setLoading] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const startCheckout = async (planKey: PlanKey) => {
    setError(null);
    setLoading(`checkout:${planKey}`);
    try {
      const data = await $fetch<{ checkout_url: string }>("/subscription/checkout", {
        method: "POST",
        body: { plan: planKey },
      });

      window.location.href = data.checkout_url;
    } catch (e) {
      setError(extractMessage(e));
      setLoading(null);
    }
  };

  const swapPlan = async (planKey: PlanKey) => {
    const ok = await confirm({
      message: `Switch to the ${labelOf(subscription.plans, planKey)} plan?`,
      description: subscription.on_trial
        ? planKey === "pro"
          ? "Your trial keeps its end date; the new plan's price applies from then."
          : "Your trial will end and billing for the new plan will start immediately."
        : "Stripe prorates the change.",
      confirmLabel: "Switch plan",
    });

    if (!ok) {
      return;
    }

    setError(null);
    setLoading(`swap:${planKey}`);
    try {
      await $fetch("/subscription/swap", {
        method: "POST",
        body: { plan: planKey },
      });
      router.reload({
        onFinish: () => {
          return setLoading(null);
        },
      });
    } catch (e) {
      setError(extractMessage(e));
      setLoading(null);
    }
  };

  const openPortal = async () => {
    setError(null);
    setLoading("portal");
    try {
      const data = await $fetch<{ portal_url: string }>("/subscription/portal", {
        method: "POST",
      });

      window.location.href = data.portal_url;
    } catch (e) {
      setError(extractMessage(e));
      setLoading(null);
    }
  };

  /** Cancels into the grace period. No confirmation dialog: `resume` undoes it in one click. */
  const cancel = async () => {
    setError(null);
    setLoading("cancel");
    try {
      await $fetch("/subscription/cancel", { method: "POST" });
      router.reload({
        onFinish: () => {
          return setLoading(null);
        },
      });
    } catch (e) {
      setError(extractMessage(e));
      setLoading(null);
    }
  };

  const resume = async () => {
    setError(null);
    setLoading("resume");
    try {
      await $fetch("/subscription/resume", { method: "POST" });
      router.reload({
        onFinish: () => {
          return setLoading(null);
        },
      });
    } catch (e) {
      setError(extractMessage(e));
      setLoading(null);
    }
  };

  return { loading, error, startCheckout, swapPlan, openPortal, cancel, resume };
}
