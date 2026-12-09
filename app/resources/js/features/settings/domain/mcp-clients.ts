/**
 * Per-client MCP setup, because every client spells the same three facts —
 * endpoint, transport, bearer header — differently, and getting one key name
 * wrong (`url` vs `serverUrl` vs `httpUrl`) fails silently at startup.
 *
 * Each snippet was taken from that client's own documentation. When one of
 * them changes its config format, this file is the only thing to correct.
 */
export type McpClient = {
  id: string;
  label: string;
  /** Where the snippet goes, in one line. */
  instruction: string;
  snippet: (url: string, key: string) => string;
};

export const MCP_CLIENTS: McpClient[] = [
  {
    id: "claude-code",
    label: "Claude Code",
    instruction: "Run this in your terminal.",
    snippet: (url, key) => {
      return `claude mcp add --transport http zilfu \\\n  ${url} \\\n  --header "Authorization: Bearer ${key}"`;
    },
  },
  {
    id: "codex",
    label: "Codex",
    instruction: "Add this to ~/.codex/config.toml.",
    snippet: (url, key) => {
      return `[mcp_servers.zilfu]\nurl = "${url}"\n\n[mcp_servers.zilfu.http_headers]\nAuthorization = "Bearer ${key}"`;
    },
  },
  {
    id: "cursor",
    label: "Cursor",
    instruction: "Add this to ~/.cursor/mcp.json, or .cursor/mcp.json for one project.",
    snippet: (url, key) => {
      return json({ mcpServers: { zilfu: { url, headers: { Authorization: `Bearer ${key}` } } } });
    },
  },
  {
    id: "gemini-cli",
    label: "Gemini CLI",
    instruction: "Add this to ~/.gemini/settings.json.",
    snippet: (url, key) => {
      return json({
        mcpServers: { zilfu: { httpUrl: url, headers: { Authorization: `Bearer ${key}` } } },
      });
    },
  },
  {
    id: "windsurf",
    label: "Windsurf",
    instruction: "Add this to ~/.codeium/windsurf/mcp_config.json.",
    snippet: (url, key) => {
      return json({
        mcpServers: { zilfu: { serverUrl: url, headers: { Authorization: `Bearer ${key}` } } },
      });
    },
  },
  {
    id: "warp",
    label: "Warp",
    instruction: "Paste this into Settings → AI → MCP Servers → Add.",
    snippet: (url, key) => {
      return json({ zilfu: { url, headers: { Authorization: `Bearer ${key}` } } });
    },
  },
  {
    id: "amp",
    label: "Amp",
    instruction: "Add this to your Amp settings.json.",
    snippet: (url, key) => {
      return json({
        "amp.mcpServers": { zilfu: { url, headers: { Authorization: `Bearer ${key}` } } },
      });
    },
  },
];

function json(value: unknown): string {
  return JSON.stringify(value, null, 2);
}
