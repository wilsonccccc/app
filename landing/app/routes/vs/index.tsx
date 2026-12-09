import { ArrowLeftRight, ArrowUpRight, Building2, Layers, Users } from "lucide-react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { comparisons } from "~/data/comparisons";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social media scheduler comparisons: Zilfu vs 15 tools";

const description =
  "Zilfu vs Hootsuite, Buffer, Later, Metricool and 11 more schedulers. What each one meters (seats, accounts, workspaces) and where each wins.";

const url = `${siteOrigin}/vs`;

const image = openGraphImage("/vs");

// When the rival pricing behind every comparison was last checked.
const reviewed = "June 2026";

export function meta() {
  return [
    { title: pageTitle },
    { name: "description", content: description },
    { name: "robots", content: "index,follow" },
    { tagName: "link", rel: "canonical", href: url },
    { property: "og:title", content: pageTitle },
    { property: "og:description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:url", content: url },
    { property: "og:site_name", content: "Zilfu" },
    { property: "og:image", content: image },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: pageTitle },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: image },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "CollectionPage",
        "@id": `${url}#webpage`,
        url,
        name: "Zilfu comparisons",
        isPartOf: { "@id": `${siteOrigin}/#website` },
        about: { "@id": `${siteOrigin}/#software` },
        publisher: { "@id": `${siteOrigin}/#organization` },
        mainEntity: { "@id": `${url}#comparisons` },
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "ItemList",
        "@id": `${url}#comparisons`,
        name: "Zilfu social media scheduler comparisons",
        numberOfItems: comparisons.length,
        itemListOrder: "https://schema.org/ItemListUnordered",
        itemListElement: comparisons.map((comparison, index) => {
          return {
            "@type": "ListItem",
            position: index + 1,
            name: `Zilfu vs ${comparison.name}`,
            url: `${siteOrigin}${comparison.path}`,
          };
        }),
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "Comparisons", item: url },
        ],
      },
    },
  ];
}

const link = "underline decoration-muted-foreground/40 underline-offset-4 hover:text-foreground";

const meters = [
  {
    icon: Users,
    title: "Per person",
    rivals: "Hootsuite, Sprout Social, Agorapulse",
    body: "The freelancer you hired for a month and the client who only wants to look both cost you a seat.",
  },
  {
    icon: Layers,
    title: "Per account or social set",
    rivals: "Later, Planoly, Pallyy",
    body: "One profile per network, so a second Instagram means a second charge.",
  },
  {
    icon: Building2,
    title: "Per workspace",
    rivals: "Planable",
    body: "The one that hurts agencies, because a workspace is exactly how you separate one client from the next.",
  },
];

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="inline-flex items-center gap-2 text-sm text-muted-foreground">
            <ArrowLeftRight className="size-4" aria-hidden />
            {comparisons.length} comparisons · Updated {reviewed}
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Zilfu vs <span className="text-muted-foreground">every other scheduler.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Sourced comparisons against the tools people actually shortlist us against. Where a
            rival genuinely wins, we say so on its page.
          </p>
        </section>

        <section aria-label="Comparisons" className="py-16 sm:py-24">
          <ul className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {comparisons.map((comparison) => {
              return (
                <li key={comparison.path}>
                  <a
                    href={comparison.path}
                    className="group flex h-full flex-col gap-3 rounded-[1.75rem] border p-7 transition-colors hover:bg-muted/40"
                  >
                    <span className="flex items-center justify-between gap-4">
                      <span className="text-xl font-semibold tracking-tight">
                        <span className="text-muted-foreground">Zilfu vs</span> {comparison.name}
                      </span>
                      <ArrowUpRight
                        className="size-5 shrink-0 text-muted-foreground transition-colors group-hover:text-foreground"
                        aria-hidden
                      />
                    </span>
                    <span className="text-[15px] leading-6 text-pretty text-muted-foreground">
                      {comparison.blurb}
                    </span>
                  </a>
                </li>
              );
            })}
          </ul>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Three ways a cheap plan <span className="text-muted-foreground">gets expensive.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Almost every comparison here comes down to one of these meters.
            </p>
          </div>
          <div>
            <ul className="border-t">
              {meters.map((meter) => {
                const Icon = meter.icon;

                return (
                  <li key={meter.title} className="flex gap-5 border-b py-6 sm:py-7">
                    <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-muted text-foreground">
                      <Icon className="size-5" aria-hidden />
                    </span>
                    <div>
                      <h3 className="text-xl leading-snug font-medium tracking-tight">
                        {meter.title}
                      </h3>
                      <p className="mt-1 text-sm text-muted-foreground">{meter.rivals}</p>
                      <p className="mt-3 text-pretty text-muted-foreground">{meter.body}</p>
                    </div>
                  </li>
                );
              })}
            </ul>
            <p className="mt-8 text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground">
              <span className="text-foreground">Zilfu uses none of them.</span> One flat plan holds
              several accounts per network, unlimited teammates, workspaces and approvals, from{" "}
              <Link to="/pricing" className={link}>
                $19/month
              </Link>
              . Between tiers only the account cap changes.
            </p>
          </div>
        </section>

        <section className="mx-auto max-w-3xl pb-24 text-center sm:pb-32">
          <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            How we write these.
          </h2>
          <p className="mt-6 text-lg leading-8 text-pretty text-muted-foreground">
            Every price and limit was checked against the rival's own pricing page, and each page
            carries the date it was last reviewed. Where a competitor is genuinely better we say so:
            Metricool's analytics are deeper than ours, for one. Vendor pricing moves often, so
            check the current rate before you switch, and if you spot something stale,{" "}
            <a href="mailto:hello@zilfu.app" className={link}>
              tell us
            </a>
            .
          </p>
          <p className="mt-6 text-pretty text-muted-foreground">
            Not comparing us to anything in particular? See{" "}
            <Link to="/for/agencies" className={link}>
              Zilfu for agencies
            </Link>{" "}
            if you run social for clients, or{" "}
            <Link to="/for/business" className={link}>
              Zilfu for business
            </Link>{" "}
            if you run several accounts for one brand.
          </p>
        </section>
      </main>
      <FinalCta />
    </>
  );
}
