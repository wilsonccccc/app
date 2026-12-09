import { expect, it } from "vitest";
import { MCP_CLIENTS } from "./mcp-clients";

const URL = "https://zilfu.app/mcp/social-media";
const KEY = "9|zlf_key";

it("carries the endpoint and the key into every client's config", () => {
  for (const client of MCP_CLIENTS) {
    const snippet = client.snippet(URL, KEY);

    expect(snippet, client.label).toContain(URL);
    expect(snippet, client.label).toContain(`Bearer ${KEY}`);
  }
});

/**
 * Each client names the endpoint differently and a wrong key fails silently at
 * startup, so the field names are pinned here against their own docs.
 */
function serverEntry(id: string): Record<string, unknown> {
  const parsed = JSON.parse(
    MCP_CLIENTS.find((client) => {
      return client.id === id;
    })!.snippet(URL, KEY),
  );

  const root = parsed[Object.keys(parsed)[0]];

  /** Warp's snippet is the server entry itself; everyone else nests it. */
  return root.zilfu ?? root;
}

it("uses the endpoint field each client actually reads", () => {
  expect(serverEntry("cursor")).toHaveProperty("url");
  expect(serverEntry("gemini-cli")).toHaveProperty("httpUrl");
  expect(serverEntry("windsurf")).toHaveProperty("serverUrl");
  expect(serverEntry("amp")).toHaveProperty("url");
  expect(serverEntry("warp")).toHaveProperty("url");
});

it("writes valid toml headers for codex", () => {
  const codex = MCP_CLIENTS.find((client) => {
    return client.id === "codex";
  })!.snippet(URL, KEY);

  expect(codex).toContain("[mcp_servers.zilfu]");
  expect(codex).toContain("[mcp_servers.zilfu.http_headers]");
  expect(codex).toContain(`Authorization = "Bearer ${KEY}"`);
});
