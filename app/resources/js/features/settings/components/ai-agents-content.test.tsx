// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it, vi } from "vitest";
import { ConfirmationContext } from "@/shared/hooks/use-confirmation";
import { AiAgentsContent } from "./ai-agents-content";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const $fetch = vi.hoisted(() => {
  return vi.fn();
});

vi.mock("@/shared/lib/api", () => {
  return { $fetch };
});

const KEY = "7|zlf_realkeyvalue0000000000000000000000000abcde";
const MASKED = "7|zlf_••••••••••••••••••••••••abcde";

const writeText = vi.fn(() => {
  return Promise.resolve();
});

const APIKEY = {
  id: 7,
  masked: MASKED,
  created_at: "2026-08-01T10:00:00Z",
  last_used_at: null,
};

function renderContent(apiKey: typeof APIKEY | null = APIKEY) {
  render(
    <ConfirmationContext.Provider
      value={() => {
        return Promise.resolve(true);
      }}
    >
      <AiAgentsContent apiKey={apiKey} mcpUrl="https://zilfu.app/mcp/social-media" />
    </ConfirmationContext.Provider>,
  );

  const user = userEvent.setup();

  /** user-event installs its own clipboard on setup; ours has to land after it. */
  Object.defineProperty(navigator, "clipboard", { value: { writeText }, configurable: true });

  return user;
}

beforeEach(() => {
  vi.clearAllMocks();
  $fetch.mockResolvedValue({
    id: 7,
    masked: MASKED,
    value: KEY,
    created_at: "2026-08-01T10:00:00Z",
    last_used_at: null,
  });
});

it("keeps the key masked until it is asked for", async () => {
  const user = renderContent();

  expect(screen.getByTestId("api-key-value")).toHaveTextContent(MASKED);
  expect($fetch).not.toHaveBeenCalled();

  await user.click(screen.getByRole("button", { name: "Reveal" }));

  expect($fetch).toHaveBeenCalledWith("/api-tokens/reveal", { method: "POST" });
  expect(screen.getByTestId("api-key-value")).toHaveTextContent(KEY);

  await user.click(screen.getByRole("button", { name: "Hide" }));

  expect(screen.getByTestId("api-key-value")).toHaveTextContent(MASKED);
});

it("copies a setup command with the real key in it", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("button", { name: "Copy Claude Code" }));

  expect(writeText).toHaveBeenCalledWith(expect.stringContaining(`Bearer ${KEY}`));
  expect(writeText).toHaveBeenCalledWith(expect.stringContaining("claude mcp add"));
});

it("quotes the key in the CLI command, which a shell would otherwise split on its pipe", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("button", { name: "Copy CLI" }));

  expect(writeText).toHaveBeenCalledWith(`npx @zilfu/cli login --token "${KEY}"`);
});

it("swaps in another client's config, key and all", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("tab", { name: "Cursor" }));

  expect(screen.getByText(/~\/.cursor\/mcp.json/)).toBeInTheDocument();

  await user.click(screen.getByRole("button", { name: "Copy Cursor" }));

  const [copied] = writeText.mock.lastCall as unknown as [string];

  expect(JSON.parse(copied)).toEqual({
    mcpServers: {
      zilfu: {
        url: "https://zilfu.app/mcp/social-media",
        headers: { Authorization: `Bearer ${KEY}` },
      },
    },
  });
});

it("copies the MCP endpoint without reaching for the key", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("button", { name: "Copy MCP endpoint" }));

  expect(writeText).toHaveBeenCalledWith("https://zilfu.app/mcp/social-media");
  expect($fetch).not.toHaveBeenCalled();
});

it("offers Claude the endpoint on its own, with no key anywhere near it", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("button", { name: "Copy MCP endpoint for Claude" }));

  expect(writeText).toHaveBeenCalledWith("https://zilfu.app/mcp/social-media");
  expect($fetch).not.toHaveBeenCalled();
});

it("shows the new key straight after a rotate", async () => {
  const user = renderContent();

  $fetch.mockResolvedValue({
    id: 8,
    masked: "8|zlf_••••••••••••••••••••••••zzzzz",
    value: "8|zlf_brandnewkey000000000000000000000000zzzzz",
    created_at: "2026-08-21T10:00:00Z",
    last_used_at: null,
  });

  await user.click(screen.getByRole("button", { name: "Rotate" }));

  expect($fetch).toHaveBeenCalledWith("/api-tokens/rotate", { method: "POST" });
  expect(screen.getByTestId("api-key-value")).toHaveTextContent("brandnewkey");
});

/**
 * Signup mints the key and a migration backfilled the rest, so an account with
 * none is the case both missed. The screen has to stay usable anyway: reading
 * the key is what mints it, so Reveal is the way back to a working state.
 */
it("stays usable for an account that has no key on record", async () => {
  const user = renderContent(null);

  expect(screen.getByText(/No key yet/)).toBeInTheDocument();
  expect($fetch).not.toHaveBeenCalled();

  await user.click(screen.getByRole("button", { name: "Reveal" }));

  expect($fetch).toHaveBeenCalledWith("/api-tokens/reveal", { method: "POST" });
  expect(screen.getByTestId("api-key-value")).toHaveTextContent(KEY);
  /** The record arrived with it, so the card stops saying there is none. */
  expect(screen.queryByText(/No key yet/)).not.toBeInTheDocument();
});

/** Nothing to paste yet, so the snippet says what belongs there instead. */
it("puts a placeholder in the setup snippets when there is no key", () => {
  renderContent(null);

  expect(screen.getByTestId("api-key-value")).toHaveTextContent("<your-api-key>");
});
