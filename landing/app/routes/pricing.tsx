import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import { ArrowDown, ArrowRight, Check, Plus, Tag } from "lucide-react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import {
  featureGroups,
  formatLimit,
  formatPrice,
  planDescriptions,
  type Pricing,
  type PricingPlan,
} from "~/data/pricing";
import { openGraphImage, siteOrigin } from "~/lib/meta";
import { getPricing } from "~/lib/pricing.server";
import type { Route } from "./+types/pricing";

export async function loader() {
  return getPricing();
}

export const headers: Route.HeadersFunction = ({ errorHeaders, loaderHeaders }) => {
  return errorHeaders ?? loaderHeaders;
};

function pricingFaq(pricing: Pricing) {
  const capacity = pricing.plans
    .map((plan) => {
      return `${plan.label} ${plan.account_limit}`;
    })
    .join(", ");

  const trialPlan = pricing.plans.find((plan) => {
    return plan.trial_available;
  });

  const trial = trialPlan && pricing.trial_days > 0;

  const unlimitedPosts = pricing.plans.every((plan) => {
    return plan.monthly_post_limit === null;
  });

  const unlimitedTeam = pricing.plans.every((plan) => {
    return plan.team_member_limit === null;
  });

  return [
    {
      question: "Do I need a credit card to get started?",
      answer: trial
        ? "No. Start for free, no credit card required. Add a card whenever you're ready to keep going after your trial."
        : "Yes. Every plan takes your card and starts billing at checkout.",
    },
    {
      question: "What's the difference between the plans?",
      answer: `Choose the social-account capacity you need: ${capacity}. Scheduling, analytics, bio pages, webhooks, API access, and unlimited workspaces are available on every plan.`,
    },
    {
      question: "Is there a monthly post limit?",
      answer: unlimitedPosts
        ? "No. Every plan includes unlimited posts across every workspace you own. Your plan determines how many social accounts you can connect, not how many posts you can publish."
        : `Monthly post allowances are ${pricing.plans
            .map((plan) => {
              return `${plan.label}: ${formatLimit(plan.monthly_post_limit)}`;
            })
            .join(", ")}. These limits are pooled across your workspaces.`,
    },
    {
      question: "Can I switch plans?",
      answer:
        "Yes, anytime from the Subscription page. Stripe prorates the change automatically. If you downgrade to a plan with fewer accounts than you currently have connected, you'll need to disconnect a few first.",
    },
    {
      question: "Are features restricted to higher tiers?",
      answer:
        "No. Every plan includes team invitations, collaborative approvals, analytics, bio pages, webhooks, API access, and unlimited workspaces. Higher tiers increase your connected-account capacity.",
    },
    {
      question: "Can I cancel anytime?",
      answer: `Yes. Cancel from your account settings whenever you like. ${trial ? "Starting is free with no card, so there's nothing to cancel if you decide not to continue. " : ""}Cancellations take effect at the end of your current billing period: you keep full access until then, then paid access ends until you resubscribe. No exit fees.`,
    },
    {
      question: "Do you charge per teammate or seat?",
      answer: unlimitedTeam
        ? "No. Every plan includes unlimited teammates. The paid price never increases when you add people."
        : `Each plan includes its team allowance in the monthly price: ${pricing.plans
            .map((plan) => {
              return `${plan.label}: ${formatLimit(plan.team_member_limit)}`;
            })
            .join(", ")}.`,
    },
  ];
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const title = "Pricing — Zilfu";
  const url = `${siteOrigin}/pricing`;

  const description = loaderData
    ? `Simple tiered pricing. Plans from ${formatPrice(
        Math.min(
          ...loaderData.plans.map((plan) => {
            return plan.monthly_price_cents;
          }),
        ),
        loaderData.currency,
      )}/month. Scheduling, approvals, analytics, and unlimited workspaces on every plan.`
    : "Compare Zilfu plans for social media scheduling, approvals, and analytics.";

  return [
    { title },
    { name: "description", content: description },
    { tagName: "link", rel: "canonical", href: url },
    { property: "og:title", content: title },
    { property: "og:description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:url", content: url },
    { property: "og:site_name", content: "Zilfu" },
    { property: "og:image", content: openGraphImage("/pricing") },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: title },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: openGraphImage("/pricing") },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "Pricing", item: url },
        ],
      },
    },
    ...(loaderData
      ? [
          {
            "script:ld+json": {
              "@context": "https://schema.org",
              "@type": "SoftwareApplication",
              name: "Zilfu",
              applicationCategory: "BusinessApplication",
              operatingSystem: "Web",
              url,
              offers: loaderData.plans.map((plan) => {
                return {
                  "@type": "Offer",
                  name: plan.label,
                  price: plan.monthly_price_cents / 100,
                  priceCurrency: loaderData.currency,
                  url,
                  priceSpecification: {
                    "@type": "UnitPriceSpecification",
                    price: plan.monthly_price_cents / 100,
                    priceCurrency: loaderData.currency,
                    billingDuration: "P1M",
                  },
                };
              }),
            },
          },
          {
            "script:ld+json": {
              "@context": "https://schema.org",
              "@type": "FAQPage",
              mainEntity: pricingFaq(loaderData).map(({ question, answer }) => {
                return {
                  "@type": "Question",
                  name: question,
                  acceptedAnswer: { "@type": "Answer", text: answer },
                };
              }),
            },
          },
        ]
      : []),
  ];
};

function featureValue(kind: string, plan: PricingPlan, currency: string) {
  switch (kind) {
    case "price":
      return `${formatPrice(plan.monthly_price_cents, currency)} / month`;
    case "account_limit":
      return formatLimit(plan.account_limit);
    case "monthly_post_limit":
      return formatLimit(plan.monthly_post_limit);
    case "team_member_limit":
      return formatLimit(plan.team_member_limit);
    case "api_rate_limit":
      return "120 / min";
    default:
      return (
        <>
          <Check className="mx-auto size-4 text-primary" aria-hidden />
          <span className="sr-only">Included</span>
        </>
      );
  }
}

function SectionHeading({ title, lead }: { title: React.ReactNode; lead?: string }) {
  return (
    <div className="mx-auto max-w-2xl text-center">
      <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{title}</h2>
      {lead && <p className="mt-4 text-lg text-pretty text-muted-foreground">{lead}</p>}
    </div>
  );
}

/**
 * The three ticks under the headline: reasons to start, read off the live
 * pricing so none of them claims more than the plans give. Billing terms are
 * left to the cards and the FAQ; up here they read as a commitment, not a perk.
 */
function heroPerks(pricing: Pricing): string[] {
  const startsFree =
    pricing.trial_days > 0 &&
    pricing.plans.some((plan) => {
      return plan.trial_available;
    });

  const unlimitedPosts = pricing.plans.every((plan) => {
    return plan.monthly_post_limit === null;
  });

  return [
    ...(startsFree ? ["Start for free", "No credit card required"] : []),
    ...(unlimitedPosts ? ["Unlimited posts"] : []),
  ];
}

export default function PricingPage({ loaderData: pricing }: Route.ComponentProps) {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="inline-flex items-center gap-2 text-sm text-muted-foreground">
            <Tag className="size-4" aria-hidden />
            Pricing
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Simple plans. <span className="text-muted-foreground">Pick what fits.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Every feature, on every plan. Choose the social-account capacity your team needs and get
            back to creating.
          </p>
          <div className="mt-8 flex flex-wrap justify-center gap-x-6 gap-y-3 text-sm text-muted-foreground">
            {heroPerks(pricing).map((label) => {
              return (
                <span key={label} className="inline-flex items-center gap-2">
                  <Check className="size-4" aria-hidden />
                  {label}
                </span>
              );
            })}
          </div>
        </section>

        <section
          aria-label="Pricing plans"
          className="mx-auto mt-16 grid max-w-5xl gap-4 sm:mt-20 md:grid-cols-3"
        >
          {pricing.plans.map((plan) => {
            const featured = plan.key === "business";

            // Every signup starts free, whichever card they clicked.
            const startsFree =
              pricing.trial_days > 0 &&
              pricing.plans.some((candidate) => {
                return candidate.trial_available;
              });

            const features = [
              `${formatLimit(plan.account_limit)} social accounts`,
              `${formatLimit(plan.monthly_post_limit)} posts`,
              "Unlimited workspaces",
              `${formatLimit(plan.team_member_limit)} team members`,
              "Collaborative approvals",
              "Analytics & client reports",
              "Link in bio",
              "Webhooks & REST APIs",
              "Priority support",
            ];

            return (
              <article
                key={plan.key}
                aria-labelledby={`plan-${plan.key}`}
                className={cn(
                  "flex flex-col rounded-2xl border p-7 sm:p-8",
                  featured && "border-primary/60 bg-muted/20",
                )}
              >
                <div className="flex items-center justify-between gap-3">
                  <h2 id={`plan-${plan.key}`} className="text-xl font-medium tracking-tight">
                    {plan.label}
                  </h2>
                  {featured && (
                    <span className="rounded-full border border-primary/40 px-2.5 py-0.5 text-xs text-primary">
                      Most popular
                    </span>
                  )}
                </div>
                <p className="mt-2 min-h-12 text-[15px] leading-6 text-pretty text-muted-foreground">
                  {planDescriptions[plan.key]}
                </p>
                <p className="mt-6 flex items-baseline gap-2">
                  <span className="text-5xl font-semibold tracking-tight">
                    {formatPrice(plan.monthly_price_cents, pricing.currency)}
                  </span>
                  <span className="text-sm text-muted-foreground">/ month</span>
                </p>
                <p className="mt-2 text-xs text-muted-foreground">
                  Billed monthly in {pricing.currency}.
                </p>
                <Button
                  asChild
                  variant={featured ? "default" : "outline"}
                  size="lg"
                  className="mt-7 w-full px-4"
                >
                  <a href={appUrl("/signup")}>
                    {startsFree ? `Start free for ${pricing.trial_days} days` : "Get started"}
                    <ArrowRight aria-hidden />
                  </a>
                </Button>
                <p className="mt-3 text-center text-xs text-muted-foreground">
                  {startsFree
                    ? "No credit card required."
                    : "Starts billing at checkout. Cancel anytime."}
                </p>
                <ul className="mt-7 grid gap-3 border-t pt-7 text-sm">
                  {features.map((feature) => {
                    return (
                      <li key={feature} className="flex items-start gap-2.5">
                        <Check
                          className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                          aria-hidden
                        />
                        {feature}
                      </li>
                    );
                  })}
                </ul>
              </article>
            );
          })}
        </section>
        <div className="pt-10 text-center">
          <a
            href="#compare"
            className="inline-flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-foreground"
          >
            Compare every feature
            <ArrowDown className="size-4" aria-hidden />
          </a>
        </div>

        <section id="compare" aria-labelledby="compare-title" className="py-24 sm:py-32">
          <SectionHeading
            title={
              <span id="compare-title">
                The whole toolkit. <span className="text-muted-foreground">At every size.</span>
              </span>
            }
            lead="Account capacity is pooled across all workspaces in your organization."
          />
          <p
            id="compare-hint"
            className="mx-auto mt-14 mb-3 max-w-5xl text-xs text-muted-foreground sm:hidden"
          >
            Scroll sideways to compare all three plans.
          </p>
          <div
            className="mx-auto max-w-5xl overflow-x-auto rounded-2xl border sm:mt-14"
            role="region"
            aria-label="Plan comparison"
            aria-describedby="compare-hint"
            tabIndex={0}
          >
            <table className="w-full min-w-160 border-collapse text-sm">
              <caption className="sr-only">
                Zilfu features compared across{" "}
                {pricing.plans
                  .map((plan) => {
                    return plan.label;
                  })
                  .join(", ")}
                .
              </caption>
              <thead>
                <tr className="border-b">
                  <th scope="col" className="w-2/5 p-5 text-left font-medium">
                    Features
                  </th>
                  {pricing.plans.map((plan) => {
                    return (
                      <th
                        key={plan.key}
                        scope="col"
                        className={cn(
                          "p-5 text-center font-medium",
                          plan.key === "pro" && "bg-muted/20",
                        )}
                      >
                        <span className="block">{plan.label}</span>
                        <span className="mt-1 block text-xs font-normal text-muted-foreground">
                          {formatPrice(plan.monthly_price_cents, pricing.currency)} / month
                        </span>
                      </th>
                    );
                  })}
                </tr>
              </thead>
              {featureGroups.map((group) => {
                return (
                  <tbody key={group.title}>
                    <tr className="border-y bg-muted/15">
                      <th
                        scope="rowgroup"
                        colSpan={4}
                        className="px-5 py-3 text-left text-xs font-medium tracking-wide text-muted-foreground uppercase"
                      >
                        {group.title}
                      </th>
                    </tr>
                    {group.features.map((feature) => {
                      return (
                        <tr key={feature.label} className="border-b last:border-b-0">
                          <th scope="row" className="p-5 text-left font-normal">
                            <details className="group">
                              <summary className="cursor-pointer list-none font-medium [&::-webkit-details-marker]:hidden">
                                {feature.label}
                                <Plus
                                  className="ml-2 inline size-3 text-muted-foreground transition-transform group-open:rotate-45 motion-reduce:transition-none"
                                  aria-hidden
                                />
                              </summary>
                              <p className="mt-2 max-w-sm text-xs leading-5 text-muted-foreground">
                                {feature.description}
                              </p>
                            </details>
                          </th>
                          {pricing.plans.map((plan) => {
                            return (
                              <td
                                key={plan.key}
                                className={cn(
                                  "p-5 text-center tabular-nums",
                                  plan.key === "pro" && "bg-muted/20",
                                )}
                              >
                                {featureValue(feature.kind, plan, pricing.currency)}
                              </td>
                            );
                          })}
                        </tr>
                      );
                    })}
                  </tbody>
                );
              })}
            </table>
          </div>
        </section>

        <section id="faq" aria-labelledby="faq-title" className="pb-24 sm:pb-32">
          <h2
            id="faq-title"
            className="text-center text-3xl font-semibold tracking-tight sm:text-4xl"
          >
            Pricing <span className="text-muted-foreground">questions.</span>
          </h2>
          <div className="mx-auto mt-14 max-w-4xl border-t">
            {pricingFaq(pricing).map(({ question, answer }, index) => {
              return (
                <details key={question} open={index === 0} className="group border-b">
                  <summary className="flex cursor-pointer list-none items-center justify-between gap-6 py-7 text-xl font-medium tracking-tight text-muted-foreground transition-colors group-open:text-foreground hover:text-foreground sm:text-2xl [&::-webkit-details-marker]:hidden">
                    {question}
                    <Plus
                      className="size-5 shrink-0 transition-transform group-open:rotate-45 motion-reduce:transition-none"
                      aria-hidden
                    />
                  </summary>
                  <p className="-mt-2 max-w-2xl pb-8 text-lg leading-8 text-pretty text-muted-foreground">
                    {answer}
                  </p>
                </details>
              );
            })}
          </div>
        </section>
      </main>
      <FinalCta />
    </>
  );
}

export function ErrorBoundary() {
  return (
    <main id="main-content" className="mx-auto max-w-2xl px-4 py-24 text-center">
      <h1 className="text-4xl font-semibold tracking-tight">Pricing is temporarily unavailable.</h1>
      <p className="mt-5 leading-7 text-muted-foreground">
        We couldn't load the current plans. Please try again shortly.
      </p>
      <div className="mt-8 flex justify-center gap-3">
        <Button asChild>
          <a href="/pricing">Try again</a>
        </Button>
        <Button asChild variant="outline">
          <Link to="/">Back to home</Link>
        </Button>
      </div>
    </main>
  );
}
