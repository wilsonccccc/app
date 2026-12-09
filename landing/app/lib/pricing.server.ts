import { appUrl } from "~/data/docs";
import type { Pricing, PricingPlan } from "~/data/pricing";

const cacheLifetime = 300_000;
const cache = new Map<string, { pricing: Pricing; expiresAt: number }>();
const pending = new Map<string, Promise<Pricing>>();

function isLimit(value: unknown): value is number | null {
  return value === null || (Number.isSafeInteger(value) && (value as number) >= 0);
}

function isPlan(value: unknown): value is PricingPlan {
  if (!value || typeof value !== "object") {
    return false;
  }

  const plan = value as Record<string, unknown>;

  return (
    ["pro", "business", "scale"].includes(plan.key as string) &&
    typeof plan.label === "string" &&
    plan.label.trim().length > 0 &&
    Number.isSafeInteger(plan.account_limit) &&
    (plan.account_limit as number) > 0 &&
    Number.isSafeInteger(plan.monthly_price_cents) &&
    (plan.monthly_price_cents as number) >= 0 &&
    isLimit(plan.monthly_post_limit) &&
    isLimit(plan.team_member_limit) &&
    typeof plan.trial_available === "boolean"
  );
}

function readPricing(value: unknown): Pricing {
  if (!value || typeof value !== "object") {
    throw new Error("Invalid pricing response");
  }

  const pricing = value as Record<string, unknown>;

  if (
    typeof pricing.currency !== "string" ||
    !/^[A-Z]{3}$/.test(pricing.currency) ||
    !Number.isSafeInteger(pricing.trial_days) ||
    (pricing.trial_days as number) < 0 ||
    !Array.isArray(pricing.plans) ||
    pricing.plans.length !== 3 ||
    !pricing.plans.every(isPlan) ||
    new Set(
      pricing.plans.map((plan) => {
        return plan.key;
      }),
    ).size !== 3
  ) {
    throw new Error("Invalid pricing response");
  }

  return pricing as Pricing;
}

export async function getPricing(): Promise<Pricing> {
  const endpoint = process.env.PRICING_API_URL || appUrl("/api/pricing");
  const cached = cache.get(endpoint);

  if (cached && cached.expiresAt > Date.now()) {
    return cached.pricing;
  }

  const active = pending.get(endpoint);

  if (active) {
    return active;
  }

  const request = (async () => {
    try {
      const response = await fetch(endpoint, {
        headers: { Accept: "application/json" },
        signal: AbortSignal.timeout(5_000),
      });

      if (!response.ok) {
        throw new Error("Pricing request failed");
      }

      const pricing = readPricing(await response.json());

      cache.set(endpoint, { pricing, expiresAt: Date.now() + cacheLifetime });

      return pricing;
    } catch {
      throw new Response("Pricing is temporarily unavailable. Please try again shortly.", {
        status: 503,
        headers: { "Cache-Control": "no-store", "Retry-After": "60" },
      });
    }
  })();

  pending.set(endpoint, request);
  try {
    return await request;
  } finally {
    pending.delete(endpoint);
  }
}
