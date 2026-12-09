import { useForm, usePage } from "@inertiajs/react";
import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@zilfu/ui/dialog";
import { CheckIcon, LoaderCircleIcon, SparklesIcon } from "lucide-react";
import { useEffect } from "react";
import { capture } from "@/analytics";
import { useTimezones } from "@/shared/hooks/use-timezones";
import { planFeatures } from "../domain/plans";

const stayOpen = (event: Event) => {
  event.preventDefault();
};

/**
 * The free trial, presented to a new owner as already theirs: "you've got a
 * trial", and one button that acknowledges it rather than a choice to make.
 * Pressing it is what starts the Stripe trial behind the scenes.
 *
 * Deliberately impossible to dismiss: with no plan there is nothing to connect
 * or publish. The browser's timezone goes along, so the new workspace starts
 * on local time; the server answers with a full page visit, which clears it.
 */
export function TrialOfferDialog() {
  const { trial_offer: offer, flash } = usePage().props;
  const { detected: timezone } = useTimezones();
  const form = useForm({ timezone });
  const days = offer?.days;

  useEffect(() => {
    if (days) {
      capture("trial_offer_viewed", { days });
    }
  }, [days]);

  if (!offer) {
    return null;
  }

  const start = () => {
    capture("trial_start_clicked", { days: offer.days });
    form.post("/paywall/trial");
  };

  return (
    <Dialog open>
      <DialogContent
        showCloseButton={false}
        onEscapeKeyDown={stayOpen}
        onPointerDownOutside={stayOpen}
        onInteractOutside={stayOpen}
        className="gap-0 overflow-hidden p-0 sm:max-w-lg"
      >
        <div className="flex flex-col items-center gap-4 bg-linear-to-b from-primary/15 to-transparent px-6 pt-8 pb-6 text-center">
          <span className="flex size-12 items-center justify-center rounded-2xl bg-primary/15 text-primary ring-1 ring-primary/20">
            <SparklesIcon className="size-6" aria-hidden="true" />
          </span>
          <DialogHeader className="items-center gap-2 text-center">
            <DialogTitle className="text-2xl tracking-tight">
              You&apos;ve got a {offer.days}-day {offer.plan.label} trial
            </DialogTitle>
            <DialogDescription className="text-balance">
              Everything in {offer.plan.label} is yours for the next {offer.days} days. No credit
              card needed.
            </DialogDescription>
          </DialogHeader>
        </div>

        <div className="flex flex-col gap-5 px-6 pb-6">
          {flash.error && (
            <Alert variant="destructive">
              <AlertDescription>{flash.error}</AlertDescription>
            </Alert>
          )}

          <ul className="grid gap-x-4 gap-y-3 rounded-xl border bg-muted/30 p-4 text-sm sm:grid-cols-2">
            {planFeatures(offer.plan).map((feature) => {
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

          <Button size="lg" className="w-full" onClick={start} disabled={form.processing}>
            {form.processing && <LoaderCircleIcon className="animate-spin" aria-hidden="true" />}
            {form.processing ? "Setting things up…" : "Let's go"}
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  );
}
