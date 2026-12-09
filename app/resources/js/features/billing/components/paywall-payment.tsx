import { PaymentElement, useCheckout } from "@stripe/react-stripe-js/checkout";
import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import { Skeleton } from "@zilfu/ui/skeleton";
import { LoaderCircleIcon, LockKeyholeIcon } from "lucide-react";
import { useId, useState } from "react";
import { capture } from "@/analytics";
import { paywallSummary } from "../domain/plans";
import type { PlanInfo } from "../types";

/**
 * The card form and the pay button, inside a CheckoutProvider for one plan.
 * confirm() handles payment, 3DS, and navigation to the session's return URL.
 */
export function PaywallPayment({ plan }: { plan: PlanInfo }) {
  const state = useCheckout();
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const formId = useId();
  const summary = paywallSummary(plan);

  const onSubmit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (state.type !== "success" || submitting) {
      return;
    }

    setError(null);
    setSubmitting(true);
    capture("paywall_payment_submitted", { plan: plan.key });

    try {
      const result = await state.checkout.confirm();

      if (result.type === "error") {
        setError(result.error.message);
        setSubmitting(false);
      }
    } catch {
      setError("We couldn't process your payment. Please try again.");
      setSubmitting(false);
    }
  };

  return (
    <form
      id={formId}
      onSubmit={onSubmit}
      aria-label={`${plan.label} payment`}
      className="flex flex-col gap-4"
    >
      {state.type === "error" ? (
        <Alert variant="destructive">
          <AlertDescription>{state.error.message}</AlertDescription>
        </Alert>
      ) : (
        <div aria-busy={state.type === "loading"}>
          {state.type === "loading" && (
            <div role="status" className="flex flex-col gap-4">
              <span className="sr-only">Loading payment form</span>
              <Skeleton className="h-10 w-full" />
              <Skeleton className="h-4 w-24" />
              <Skeleton className="h-10 w-full" />
              <div className="grid grid-cols-2 gap-3">
                <Skeleton className="h-10" />
                <Skeleton className="h-10" />
              </div>
            </div>
          )}
          {state.type === "success" && <PaymentElement options={{ layout: "tabs" }} />}
        </div>
      )}

      {error && (
        <Alert variant="destructive" id="payment-error">
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      )}

      <Button
        type="submit"
        size="lg"
        className="w-full"
        disabled={state.type !== "success" || submitting}
        aria-describedby={error ? "payment-summary payment-error" : "payment-summary"}
      >
        {submitting && <LoaderCircleIcon className="animate-spin" aria-hidden="true" />}
        {submitting ? "Processing…" : summary.action}
      </Button>

      <div className="flex flex-col items-center gap-1 text-center">
        <p id="payment-summary" className="text-xs text-muted-foreground">
          {summary.note}
        </p>
        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
          <LockKeyholeIcon className="size-3.5" aria-hidden="true" />
          Secure payment with Stripe
        </p>
      </div>
    </form>
  );
}
