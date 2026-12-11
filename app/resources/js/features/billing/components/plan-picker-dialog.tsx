import { usePage } from "@inertiajs/react";
import { CheckoutProvider } from "@stripe/react-stripe-js/checkout";
// The plain entry point loads Stripe.js on every page, as soon as it is imported.
import { loadStripe } from "@stripe/stripe-js/pure";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@zilfu/ui/dialog";
import { Label } from "@zilfu/ui/label";
import { RadioGroup, RadioGroupItem } from "@zilfu/ui/radio-group";
import { CheckIcon } from "lucide-react";
import { useCallback, useEffect, useMemo, useState, useSyncExternalStore } from "react";
import { capture } from "@/analytics";
import { usePlanPicker } from "@/shared/hooks/use-plan-picker";
import { useTimezones } from "@/shared/hooks/use-timezones";
import { $fetch } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";
import type { PlanKey } from "@/shared/types";
import { formatPrice, PLAN_TAGLINES, planFeatures } from "../domain/plans";
import type { PlanInfo } from "../types";
import { PaywallPayment } from "./paywall-payment";

type PlanPickerProps = {
  required: boolean;
  trial_ended: boolean;
  plans: PlanInfo[];
  stripe_key: string;
};

const stayOpen = (event: Event) => {
  event.preventDefault();
};

function subscribeToTheme(onChange: () => void) {
  const observer = new MutationObserver(onChange);

  observer.observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });

  return () => {
    return observer.disconnect();
  };
}

function isDarkTheme() {
  return document.documentElement.classList.contains("dark");
}

function errorMessage(error: unknown): string {
  const message = (error as { data?: { message?: string } } | null)?.data?.message;

  return message || "We couldn't load the payment form. Close this and try again.";
}

/**
 * Choosing a plan and paying for it, as a dialog over the app rather than a
 * page of its own.
 *
 * Two ways in. An owner with no plan (trial ended, or never had one) sees it
 * over every page and cannot dismiss it, since there is nothing to do in the
 * app without one. A trialist opens it from an Upgrade button and can close
 * it: paying starts the plan today and ends the trial.
 */
export function PlanPickerDialog() {
  const { plan_picker: picker } = usePage().props;
  const { open, hide } = usePlanPicker();

  if (!picker) {
    return null;
  }

  const shown = picker.required || open;

  return (
    <Dialog
      open={shown}
      onOpenChange={(next) => {
        if (!next && !picker.required) {
          hide();
        }
      }}
    >
      <DialogContent
        showCloseButton={!picker.required}
        onEscapeKeyDown={picker.required ? stayOpen : undefined}
        onPointerDownOutside={picker.required ? stayOpen : undefined}
        onInteractOutside={picker.required ? stayOpen : undefined}
        className="gap-0 overflow-hidden p-0 sm:max-w-5xl"
      >
        {shown && <PlanPickerContent picker={picker} />}
      </DialogContent>
    </Dialog>
  );
}

/** Mounted only while open, so Stripe.js loads when someone is about to pay. */
function PlanPickerContent({ picker }: { picker: PlanPickerProps }) {
  const { plan: requested } = usePlanPicker();
  const [planKey, setPlanKey] = useState<PlanKey>(requested ?? "pro");
  const { detected: timezone } = useTimezones();

  const stripe = useMemo(() => {
    return loadStripe(picker.stripe_key);
  }, [picker.stripe_key]);

  const dark = useSyncExternalStore(subscribeToTheme, isDarkTheme, () => {
    return false;
  });

  // Stripe's iframe needs explicit colors and its own font source.
  const elementsOptions = useMemo(() => {
    return {
      fonts: [
        { cssSrc: "https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600&display=swap" },
      ],
      appearance: {
        theme: dark ? ("night" as const) : ("stripe" as const),
        variables: {
          colorPrimary: dark ? "#60a5fa" : "#2563eb",
          colorBackground: dark ? "#262626" : "#ffffff",
          colorText: dark ? "#fafafa" : "#101014",
          colorTextSecondary: dark ? "#a3a3a3" : "#686b72",
          colorDanger: dark ? "#f87171" : "#dc2626",
          fontFamily: '"Outfit", sans-serif',
          fontSizeBase: "14px",
          borderRadius: "8px",
        },
      },
    };
  }, [dark]);

  const plan =
    picker.plans.find((candidate) => {
      return candidate.key === planKey;
    }) ?? picker.plans[0];

  useEffect(() => {
    capture("paywall_viewed", {
      plan: requested ?? "pro",
      trial_ended: picker.trial_ended,
      required: picker.required,
    });
  }, [requested, picker.trial_ended, picker.required]);

  /**
   * A Checkout Session's price is fixed, so every plan gets its own:
   * the provider below is keyed by plan and asks for a fresh secret on switch.
   */
  const fetchClientSecret = useCallback(async () => {
    try {
      const data = await $fetch<{ client_secret: string }>("/paywall/session", {
        method: "POST",
        body: { plan: plan.key, timezone },
      });

      return data.client_secret;
    } catch (error) {
      throw new Error(errorMessage(error), { cause: error });
    }
  }, [plan.key, timezone]);

  const title = picker.trial_ended
    ? "Your free trial has ended"
    : picker.required
      ? "Choose your plan"
      : "Upgrade your plan";

  const description = picker.trial_ended
    ? "Pick a plan to switch your accounts back on. Everything you've set up is still here."
    : picker.required
      ? "Every plan includes unlimited workspaces and posts."
      : "Pick the plan that fits. Everything you've set up comes with you.";

  return (
    <div className="grid lg:grid-cols-[minmax(0,1fr)_24rem]">
      <section
        aria-labelledby="plan-picker-plans"
        className="flex min-w-0 flex-col gap-6 p-6 sm:p-8"
      >
        <DialogHeader className="gap-2">
          <DialogTitle className="text-2xl tracking-tight">{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>

        <h3 id="plan-picker-plans" className="sr-only">
          Available plans
        </h3>
        <RadioGroup
          value={plan.key}
          onValueChange={(value) => {
            return setPlanKey(value as PlanKey);
          }}
          aria-labelledby="plan-picker-plans"
          className="grid gap-3 sm:grid-cols-3"
        >
          {picker.plans.map((option) => {
            return (
              <Label
                key={option.key}
                htmlFor={`plan-picker-${option.key}`}
                className={cn(
                  "flex cursor-pointer flex-col items-start gap-2 rounded-xl border bg-card p-4 text-card-foreground shadow-xs transition-colors hover:border-primary/50 focus-within:ring-3 focus-within:ring-ring/50",
                  option.key === plan.key && "border-primary ring-1 ring-primary",
                )}
              >
                <div className="flex w-full items-center justify-between gap-3">
                  <span className="text-sm font-semibold">{option.label}</span>
                  <RadioGroupItem
                    id={`plan-picker-${option.key}`}
                    value={option.key}
                    aria-label={option.label}
                    className="data-[state=checked]:border-primary data-[state=checked]:bg-primary"
                  />
                </div>
                <span className="flex items-baseline gap-1">
                  <span className="text-2xl font-semibold tracking-tight tabular-nums">
                    {formatPrice(option.monthly_price_cents)}
                  </span>
                  <span className="text-xs font-normal text-muted-foreground">/ month</span>
                </span>
                <span className="text-xs leading-4 font-normal text-muted-foreground">
                  {PLAN_TAGLINES[option.key]}
                </span>
              </Label>
            );
          })}
        </RadioGroup>

        <div className="rounded-xl border bg-muted/30 p-5">
          <h3 className="text-sm font-semibold">Everything in {plan.label}</h3>
          <ul className="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            {planFeatures(plan).map((feature) => {
              return (
                <li key={feature} className="flex items-center gap-2.5">
                  <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                    <CheckIcon className="size-3" strokeWidth={3} aria-hidden="true" />
                  </span>
                  {feature}
                </li>
              );
            })}
          </ul>
        </div>
      </section>

      <aside className="flex flex-col gap-4 border-t bg-muted/30 p-6 sm:p-8 lg:border-t-0 lg:border-l">
        <h3 className="text-sm font-semibold">Payment details</h3>
        <CheckoutProvider
          key={plan.key}
          stripe={stripe}
          options={{ fetchClientSecret, elementsOptions }}
        >
          <PaywallPayment plan={plan} />
        </CheckoutProvider>
      </aside>
    </div>
  );
}
