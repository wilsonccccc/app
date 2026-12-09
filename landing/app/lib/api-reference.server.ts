import { getJsAsset, renderApiReference } from "@scalar/server-side-rendering";
import { appOrigin } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";
import spec from "../../../openapi.json";

export const scriptPath = "/scalar/scalar.js";

const description =
  "REST API reference for Zilfu — posts, media, spaces, accounts, slots and webhooks.";

// Scalar's head tags carry the title and description; these are what it has no option for.
const extraHead = [
  '<meta name="color-scheme" content="light">',
  `<meta property="og:image" content="${openGraphImage("/docs/api")}">`,
  '<meta property="og:image:width" content="1200">',
  '<meta property="og:image:height" content="630">',
  '<meta name="twitter:card" content="summary_large_image">',
  `<meta name="twitter:image" content="${openGraphImage("/docs/api")}">`,
  `<link rel="canonical" href="${siteOrigin}/docs/api">`,
].join("\n    ");

let page: Promise<string> | undefined;

// The spec is baked in at build time, so the page is rendered once per process.
export function getApiReferencePage() {
  page ??= renderApiReference({
    pageTitle: "Zilfu API Reference",
    cdn: scriptPath,
    config: {
      content: spec,
      layout: "modern",
      showSidebar: true,
      showDeveloperTools: "never",
      hideModels: false,
      hideDownloadButton: false,
      hideTestRequestButton: false,
      hideSearch: false,
      darkMode: false,
      hideDarkModeToggle: false,
      searchHotKey: "k",
      metaData: { title: "Zilfu API Reference", description },
      favicon: "/favicon-32x32.png",
      defaultHttpClient: { targetKey: "shell", clientKey: "curl" },
      servers: [{ url: `${appOrigin}/api`, description: "Zilfu API" }],
      defaultOpenAllTags: false,
    },
  }).then((html) => {
    return html.replace("</head>", `  ${extraHead}\n  </head>`);
  });

  return page;
}

export function getApiReferenceScript() {
  return getJsAsset();
}
