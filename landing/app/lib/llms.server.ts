import { llmsSections, type LlmsPage } from "~/data/llms";
import { formatLimit, formatPrice, type Pricing } from "~/data/pricing";
import { getBlogArticles } from "~/lib/blog.server";
import { getAllDocsMarkdown, getDocsNavigation } from "~/lib/docs.server";
import { repositoryUrl, siteOrigin } from "~/lib/meta";

const summary =
  "Zilfu is an open-source social media scheduling platform for agencies, businesses, and creators. Schedule posts from a dashboard, or publish programmatically through a REST API and MCP. Connect Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook, and X accounts; manage multiple accounts per network in one workspace; route posts through client approvals; queue on recurring weekly slots; track analytics; and host a public bio link page.";

const organization =
  "Zilfu is an open-source social media scheduling and publishing platform for agencies, businesses, and creators — plan, schedule, approve, and publish to Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook, and X from one workspace.";

function link({ path, label, blurb }: LlmsPage) {
  return `- [${label}](${siteOrigin}${path === "/" ? "" : path}): ${blurb}`;
}

/** The page index both files share: curated pages, then every doc and article. */
function index() {
  const docs: LlmsPage[] = [
    ...getDocsNavigation().flatMap((section) => {
      return section.pages.map((page) => {
        return {
          path: `${page.href}.md`,
          label: `${section.title} — ${page.title}`,
          blurb: page.description,
        };
      });
    }),
    {
      path: "/docs/api",
      label: "API reference",
      blurb: "server-rendered reference for every endpoint",
    },
    {
      path: "/docs/api.json",
      label: "OpenAPI document",
      blurb: "machine-readable API specification for clients and integrations",
    },
  ];

  const articles = getBlogArticles().map((article) => {
    return { path: `/blog/${article.slug}`, label: article.title, blurb: article.excerpt };
  });

  return Object.entries(llmsSections).flatMap(([heading, pages]) => {
    const extra = heading === "Documentation" ? docs : heading === "Blog" ? articles : [];

    return [`## ${heading}`, ""].concat(pages.concat(extra).map(link), "");
  });
}

export function llmsTxt() {
  return [
    "# Zilfu",
    "",
    `> ${summary}`,
    "",
    `The full text of every guide, with pricing and supported networks, is in one file at ${siteOrigin}/llms-full.txt. Any guide is also available as Markdown: add .md to its address.`,
    "",
    ...index(),
  ].join("\n");
}

function pricingLines({ currency, trial_days: trialDays, plans }: Pricing) {
  const trialPlans = plans.filter((plan) => {
    return plan.trial_available;
  });

  return [
    "## Pricing",
    "",
    `| Plan | Price (${currency}/month) | Connected accounts | Posts per month | Team members |`,
    "| --- | --- | --- | --- | --- |",
    ...plans.map((plan) => {
      return `| ${plan.label} | ${formatPrice(plan.monthly_price_cents, currency)} | ${plan.account_limit} | ${formatLimit(plan.monthly_post_limit)} | ${formatLimit(plan.team_member_limit)} |`;
    }),
    "",
    ...(trialDays > 0 && trialPlans.length
      ? [
          `New accounts start for free with a ${trialDays}-day trial, no credit card required. Choosing a plan starts the paid subscription; otherwise the account is paused when the trial ends.`,
          "",
        ]
      : []),
    "Connected-account limits belong to the organization owner and are shared across every workspace they own.",
    "",
  ];
}

/** Without live pricing the file still serves, pointing at the pricing page instead. */
export function llmsFullTxt(pricing: Pricing | null) {
  return [
    "# Zilfu — full reference",
    "",
    `> ${summary}`,
    "",
    organization,
    "",
    "## What makes Zilfu different",
    "",
    '- Multiple accounts per network in one workspace — no per-network "social set" limits, so a client with several Facebook Pages or Instagram profiles fits in one place.',
    "- Flat pricing — every plan includes unlimited workspaces and team members with no per-seat charge.",
    "- Client approvals and unlimited reviewer seats on every paid plan, including the entry plan — not gated behind a higher paid tier.",
    `- Open source — the code is public at ${repositoryUrl} under the AGPL-3.0 license, so anyone can read it, change it and host it themselves.`,
    "",
    ...(pricing
      ? pricingLines(pricing)
      : ["## Pricing", "", `Current plans and prices: ${siteOrigin}/pricing`, ""]),
    "## Supported networks",
    "",
    "Instagram, TikTok, LinkedIn, Threads, Pinterest, and Facebook. X is available to workspaces that already have an X account connected, and new X accounts cannot be added. YouTube is in development.",
    "",
    ...index(),
    "# Zilfu documentation",
    "",
    "The full text of every guide follows.",
    "",
    getAllDocsMarkdown(),
  ].join("\n");
}
