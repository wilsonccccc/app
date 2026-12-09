import MarkdownIt from "markdown-it";
import anchor from "markdown-it-anchor";
import { appOrigin, appUrl } from "~/data/docs";
import { siteOrigin } from "~/lib/meta";

// Pages of the product itself; every other root-relative link is on this site.
const appPaths = ["/accounts", "/analytics", "/approvals", "/bio", "/inbox", "/posts", "/settings"];

function isAppPath(pathname: string) {
  return appPaths.some((appPath) => {
    return pathname === appPath || pathname.startsWith(`${appPath}/`);
  });
}

/** A root-relative link as a full URL, for text that is read outside the site. */
export function absoluteUrl(href: string) {
  return isAppPath(href.split(/[?#]/, 1)[0]) ? appUrl(href) : `${siteOrigin}${href}`;
}

// Lucide's arrow-up-right, inlined because the markdown renders to a string.
const externalArrow =
  '<svg class="ml-0.5 inline-block size-3 align-[-0.05em] opacity-70" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h10v10"/><path d="M7 17 17 7"/></svg>';

export type Heading = { id: string; title: string; level: number };

export function renderMarkdown(content: string, { outboundLinks = false, stripHtml = false } = {}) {
  const toc: Heading[] = [];
  const markdown = new MarkdownIt({ html: stripHtml });

  // Match CommonMark's html_input=strip for articles, including editorial comments.
  if (stripHtml) {
    markdown.renderer.rules.html_inline = () => {
      return "";
    };

    markdown.renderer.rules.html_block = () => {
      return "";
    };
  }

  const anchorOptions: anchor.AnchorOptions = {
    level: [2, 3],
    // League CommonMark's slug rules, so deep links made against the old docs keep
    // landing: punctuation dropped rather than kept ("what-isnt", not "what-isn't").
    slugify: (text) => {
      return text
        .trim()
        .toLowerCase()
        .replace(/[^\p{L}\p{N}\p{M}_\s-]/gu, "")
        .replace(/\s/g, "-");
    },
    permalink: anchor.permalink.ariaHidden({
      class:
        "not-prose ml-2 font-normal text-muted-foreground/60 no-underline opacity-0 transition-opacity in-[h2:hover]:opacity-100 in-[h3:hover]:opacity-100 hover:text-primary",
      placement: "after",
      renderAttrs: () => {
        return { tabindex: "-1", title: "Permalink" };
      },
    }),
    callback(token, { slug: id, title: headingTitle }) {
      toc.push({ id, title: headingTitle, level: Number(token.tag.slice(1)) });
    },
  };

  markdown.use(anchor, anchorOptions);

  // Whether each open link is external, so its closing tag can carry the arrow.
  const externalLinks: boolean[] = [];

  markdown.renderer.rules.link_open = (tokens, index, options, _env, renderer) => {
    const token = tokens[index];
    const href = token.attrGet("href");

    if (typeof href === "string" && href.startsWith("/") && !href.startsWith("//")) {
      if (isAppPath(href.split(/[?#]/, 1)[0])) {
        token.attrSet("href", appUrl(href));
        token.attrSet("target", "_blank");
        token.attrSet("rel", "noopener");
      }
    }

    const resolvedHref = token.attrGet("href");

    if (
      outboundLinks &&
      typeof resolvedHref === "string" &&
      /^(?:https?:)?\/\//.test(resolvedHref)
    ) {
      const host = new URL(resolvedHref, appOrigin).host;

      if (host !== new URL(appOrigin).host && host !== "zilfu.app") {
        token.attrSet("target", "_blank");
        token.attrSet("rel", "nofollow noopener");
      }
    }

    externalLinks.push(token.attrGet("target") === "_blank");

    return renderer.renderToken(tokens, index, options);
  };

  markdown.renderer.rules.link_close = (tokens, index, options, _env, renderer) => {
    const html = renderer.renderToken(tokens, index, options);

    return externalLinks.pop() ? `${externalArrow}${html}` : html;
  };

  markdown.renderer.rules.table_open = (tokens, index, options, _env, renderer) => {
    return `<div class="my-6 overflow-x-auto rounded-lg ring-1 ring-foreground/10">${renderer.renderToken(tokens, index, options)}`;
  };

  markdown.renderer.rules.table_close = (tokens, index, options, _env, renderer) => {
    return `${renderer.renderToken(tokens, index, options)}</div>`;
  };

  const defaultImage = markdown.renderer.rules.image!;

  markdown.renderer.rules.image = (tokens, index, options, env, renderer) => {
    tokens[index].attrSet("loading", "lazy");
    tokens[index].attrSet("decoding", "async");

    return defaultImage(tokens, index, options, env, renderer);
  };

  const html = markdown.render(content);
  const text = markdown.utils.unescapeAll(html.replace(/<[^>]*>/g, "")).trim();

  return { html, toc, text };
}
