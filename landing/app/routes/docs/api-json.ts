import spec from "../../../../openapi.json";

const body = JSON.stringify(spec);

// The OpenAPI document, baked in at build time like the /docs/api page it backs.
export function loader() {
  return new Response(body, {
    headers: { "Content-Type": "application/json; charset=utf-8" },
  });
}
