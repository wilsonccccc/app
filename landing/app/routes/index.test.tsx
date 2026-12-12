import { renderToStaticMarkup } from "react-dom/server";
import { MemoryRouter } from "react-router";
import { describe, expect, it } from "vitest";
import { SiteHeader } from "~/components/site-header";
import { llmsFullTxt, llmsTxt } from "~/lib/llms.server";
import { repositoryUrl } from "~/lib/meta";
import Page, { meta } from "~/routes/index";

function render(node: React.ReactNode) {
  return renderToStaticMarkup(<MemoryRouter>{node}</MemoryRouter>);
}

describe("open source", () => {
  it("is on the home page, with links to the repository and the license", () => {
    const html = render(<Page />);

    expect(html).toContain("Open source</span> on GitHub");
    expect(html).toContain(`href="${repositoryUrl}"`);
    expect(html).toContain(`href="${repositoryUrl}/blob/main/LICENSE"`);
    expect(html).toContain("Is Zilfu open source?");
  });

  it("is in the home page description and structured data", () => {
    const tags = JSON.stringify(meta());

    expect(tags).toContain("Open-source scheduler");
    expect(tags).toContain("agpl-3.0");
    expect(tags).toContain("Is Zilfu open source?");
  });

  it("links the repository from the header", () => {
    expect(render(<SiteHeader />)).toContain(`href="${repositoryUrl}"`);
  });

  it("is in both llms files", () => {
    expect(llmsTxt()).toContain("open-source");
    expect(llmsFullTxt(null)).toContain(repositoryUrl);
  });
});
