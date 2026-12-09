import { llmsFullTxt } from "~/lib/llms.server";
import { getPricing } from "~/lib/pricing.server";

// The superset llms.txt points at, adding live pricing to the same page index.
export async function loader() {
  const pricing = await getPricing().catch(() => {
    return null;
  });

  return new Response(llmsFullTxt(pricing), {
    headers: {
      "Content-Type": "text/plain; charset=utf-8",
      // Retry soon when pricing was unavailable, rather than caching the fallback.
      "Cache-Control": pricing ? "public, max-age=3600" : "public, max-age=60",
    },
  });
}
