import { getApiReferencePage } from "~/lib/api-reference.server";

// A resource route: Scalar renders the whole document, outside the site layout.
export async function loader() {
  return new Response(await getApiReferencePage(), {
    headers: { "Content-Type": "text/html; charset=utf-8" },
  });
}
