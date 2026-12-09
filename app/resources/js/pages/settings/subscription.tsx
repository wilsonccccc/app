import { Alert, AlertDescription, AlertTitle } from "@zilfu/ui/alert";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { InfoIcon, SparklesIcon } from "lucide-react";
import { labelOf, PlanCard, POPULAR_PLAN, UsageStat, useBillingActions } from "@/features/billing";
import type { SubscriptionInfo } from "@/features/billing";
import { AppLayout } from "@/layouts/app-layout";
import { usePlanPicker } from "@/shared/hooks/use-plan-picker";
import { formatDate } from "@/shared/lib/dates";

interface Props {
  subscription: SubscriptionInfo;
}

function Subscription({ subscription }: Props) {
  const { loading, error, startCheckout, swapPlan, openPortal, cancel, resume } =
    useBillingActions(subscription);

  const currentPlan = subscription.plan;
  // The cards only render outside the grace period, so `subscribed` — which stays
  // true while trialing and through the dunning window — is all they need to know.
  const hasSubscription = subscription.subscribed;

  // A trial with no card on file upgrades through the plan picker: pick a
  // plan, pay, and the plan starts while the trial ends. Switching the trialing
  // subscription instead would need a card first, so its cards read as plain
  // Subscribe. A cancelled trial is left to run out, and one with a card simply
  // converts, so neither is offered this.
  const { show: upgrade } = usePlanPicker();

  const upgradeOnPaywall =
    subscription.on_trial && !subscription.has_payment_method && !subscription.on_grace_period;

  // No subscription, no gift and no legacy Free plan: the server sends every
  // other page here until a plan is chosen.
  const needsPlan = currentPlan === "none" && !subscription.is_gifted;

  return (
    <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 pt-4 pb-12 md:pt-12">
      {/* Below md the layout's bar already names the page; a second title
          would only repeat it. */}
      <div className="hidden md:block">
        <h1 className="text-lg font-semibold">Subscription</h1>
        <p className="text-sm text-muted-foreground">
          {subscription.on_grace_period
            ? "Plan changes are unavailable until you resume."
            : upgradeOnPaywall
              ? "Subscribe to any plan to end your trial and start it today."
              : subscription.on_trial
                ? "Switching to Business or Scale ends your trial and starts billing immediately."
                : "Pick the plan that fits your scale. Switch anytime, prorated automatically."}
        </p>
      </div>

      {subscription.is_gifted && (
        <Alert>
          <SparklesIcon className="size-4" />
          <AlertTitle>Gifted Plan</AlertTitle>
          <AlertDescription>You have unlimited connected accounts at no cost.</AlertDescription>
        </Alert>
      )}

      {needsPlan && (
        <Alert>
          <InfoIcon className="size-4" />
          <AlertTitle>Choose a plan to continue</AlertTitle>
          <AlertDescription>Pick a plan to connect accounts and publish.</AlertDescription>
        </Alert>
      )}

      {subscription.on_grace_period && subscription.ends_at && (
        <Alert>
          <InfoIcon className="size-4" />
          <AlertTitle>
            {subscription.on_trial ? "Trial Cancelled" : "Subscription Cancelled"}
          </AlertTitle>
          <AlertDescription>
            {subscription.on_trial
              ? `Your trial runs until ${formatDate(subscription.ends_at)} and you will not be charged. Resume before then to keep the plan.`
              : `Your subscription will end on ${formatDate(subscription.ends_at)}. You can resume anytime before then.`}
          </AlertDescription>
        </Alert>
      )}

      {error && (
        <Alert variant="destructive">
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      )}

      {/* Current plan + usage */}
      <div className="flex flex-col gap-6 rounded-xl border bg-muted/30 p-6 sm:flex-row sm:items-stretch">
        <div className="flex flex-col gap-1 sm:w-56">
          <span className="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
            Current plan
          </span>
          <div className="flex items-center gap-2">
            <span className="text-2xl font-semibold tracking-tight">
              {subscription.is_gifted && currentPlan === "none"
                ? "Gifted"
                : labelOf(subscription.plans, currentPlan)}
            </span>
            {subscription.is_gifted && (
              <Badge variant="secondary" className="text-[10px]">
                Gifted
              </Badge>
            )}
          </div>
          {subscription.on_trial && subscription.trial_ends_at && (
            <span className="text-xs text-muted-foreground">
              Trial ends {formatDate(subscription.trial_ends_at)}
            </span>
          )}
        </div>

        <div className="hidden border-l sm:block" />

        <div className="grid flex-1 grid-cols-1 gap-5 sm:grid-cols-2 sm:gap-8">
          <UsageStat
            label="Social accounts"
            used={subscription.accounts_used}
            limit={subscription.is_gifted ? null : subscription.max_connectable_accounts}
          />
          <UsageStat
            label="Posts this month"
            used={subscription.posts_used_this_month}
            limit={subscription.monthly_post_limit}
          />
        </div>
      </div>

      {/* Plan grid. Hidden for the whole grace period: PlanSwapper refuses a swap on a
          cancelled subscription and checkout refuses a second one, so every button here
          would fail. Resume in the billing block below is the only way back, and the
          one-click "Cancel trial" makes this state routine rather than rare. */}
      {!subscription.is_gifted && !subscription.on_grace_period && (
        <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {subscription.plans
            .filter((plan) => {
              return plan.key !== "free";
            })
            .map((plan) => {
              return (
                <PlanCard
                  key={plan.key}
                  plan={plan}
                  isCurrent={plan.key === currentPlan && !upgradeOnPaywall}
                  isPopular={plan.key === POPULAR_PLAN}
                  hasSubscription={hasSubscription && !upgradeOnPaywall}
                  loading={loading}
                  onSubscribe={() => {
                    return upgradeOnPaywall ? upgrade(plan.key) : startCheckout(plan.key);
                  }}
                  onSwap={() => {
                    return swapPlan(plan.key);
                  }}
                />
              );
            })}
        </div>
      )}

      {/* Billing actions. `subscribed` stays true while trialing and, because past-due
          subscriptions are kept active, for the whole dunning window too — which is
          exactly when the portal has to stay reachable. */}
      {subscription.subscribed && !subscription.is_gifted && (
        <div className="flex flex-col gap-4 rounded-xl border p-5 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex flex-col gap-0.5">
            <p className="text-sm font-medium">Billing</p>
            <p className="text-xs text-muted-foreground">
              {subscription.on_grace_period
                ? "Resume to keep your plan active beyond the grace period."
                : upgradeOnPaywall && subscription.trial_ends_at
                  ? `Your trial runs until ${formatDate(subscription.trial_ends_at)}. Upgrade any time to keep everything running.`
                  : "Update payment method, download invoices, or change billing details."}
            </p>
          </div>
          <div className="flex gap-2">
            {subscription.on_grace_period ? (
              <Button onClick={resume} disabled={loading === "resume"}>
                {loading === "resume" ? "Resuming..." : "Resume plan"}
              </Button>
            ) : (
              <>
                {subscription.on_trial && (
                  <Button variant="ghost" onClick={cancel} disabled={loading === "cancel"}>
                    {loading === "cancel" ? "Cancelling..." : "Cancel trial"}
                  </Button>
                )}
                {upgradeOnPaywall ? (
                  <Button
                    onClick={() => {
                      return upgrade();
                    }}
                  >
                    Upgrade
                  </Button>
                ) : (
                  <Button variant="outline" onClick={openPortal} disabled={loading === "portal"}>
                    {loading === "portal" ? "Redirecting..." : "Open billing portal"}
                  </Button>
                )}
              </>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

Subscription.layout = (page: React.ReactNode) => {
  return <AppLayout title="Subscription">{page}</AppLayout>;
};

export default Subscription;
