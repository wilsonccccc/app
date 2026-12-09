import { readdir, readFile } from "node:fs/promises";
import matter from "gray-matter";

const CONTENT = new URL("../content/", import.meta.url);

function routePath(route, routes) {
  const parts = [];

  for (let current = route; current; current = routes[current.parentId]) {
    if (current.path) {
      parts.unshift(current.path);
    }
  }

  return `/${parts.join("/")}`;
}

async function contentPages(section) {
  const directory = new URL(`${section}/`, CONTENT);

  const files = (await readdir(directory))
    .filter((file) => {
      return file.endsWith(".md");
    })
    .toSorted();

  return Promise.all(
    files.map(async (file) => {
      const { data } = matter(await readFile(new URL(file, directory), "utf8"));

      return { slug: file.slice(0, -3), data };
    }),
  );
}

/** Read the built route metadata, preserving markdown title overrides and categories. */
export async function collectOgEntries(build) {
  const entries = [];

  for (const route of Object.values(build.routes)) {
    const path = routePath(route, build.routes);
    const apiReference = path === "/docs/api";

    if (!route.module.meta && !apiReference) {
      continue;
    }

    const section = path === "/blog/:slug" ? "blog" : path === "/docs/:slug" ? "docs" : null;

    if (path.includes(":") && !section) {
      throw new Error(`Open Graph generation needs concrete paths for ${path}`);
    }

    const pages = section ? await contentPages(section) : [{ slug: null, data: {} }];

    for (const { slug, data } of pages) {
      const pathname = slug ? path.replace(":slug", slug) : path;
      const params = slug ? { slug } : {};
      const request = new Request(`https://zilfu.app${pathname}`);
      let loaderData;

      // Pricing's title is static; its live API is deliberately not a build dependency.
      if (route.module.loader && pathname !== "/pricing") {
        loaderData = await route.module.loader({ request, params, context: {} });
      }

      let title;

      if (apiReference) {
        if (!(loaderData instanceof Response) || !loaderData.ok) {
          throw new Error("Could not render the API reference title");
        }

        title = (await loaderData.text()).match(/<title>([^<]+)<\/title>/)?.[1];
      } else {
        const metadata = route.module.meta({
          loaderData,
          params,
          location: { pathname, search: "", hash: "", state: null, key: "og" },
          matches: [],
        });

        title = metadata.find((item) => {
          return typeof item.title === "string";
        })?.title;
      }

      title = data.og_image_title ?? data.title ?? title;
      if (typeof title !== "string" || !title.trim()) {
        throw new Error(`Missing Open Graph title for ${pathname}`);
      }

      entries.push({
        path: pathname,
        title,
        category: data.category ?? data.section ?? null,
      });
    }
  }

  return entries.toSorted((a, b) => {
    return a.path.localeCompare(b.path);
  });
}
