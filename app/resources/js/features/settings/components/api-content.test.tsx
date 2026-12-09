// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it, vi } from "vitest";
import { ConfirmationContext } from "@/shared/hooks/use-confirmation";
import { ApiContent } from "./api-content";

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

function renderContent(tokens: Array<{ id: number; name: string }> = []) {
  render(
    <ConfirmationContext.Provider
      value={() => {
        return Promise.resolve(true);
      }}
    >
      <ApiContent
        apiKey={APIKEY}
        tokens={tokens.map((token) => {
          return {
            ...token,
            created_at: "2026-08-01T10:00:00Z",
            last_used_at: null,
          };
        })}
        apiUrl="https://zilfu.app/api"
      />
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

it("copies a request that runs as pasted, key and all", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("button", { name: "Copy Example request" }));

  expect(writeText).toHaveBeenCalledWith(
    expect.stringContaining("curl https://zilfu.app/api/spaces"),
  );
  expect(writeText).toHaveBeenCalledWith(expect.stringContaining(`Bearer ${KEY}`));
});

it("copies the base URL without reaching for the key", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("button", { name: "Copy Base URL" }));

  expect(writeText).toHaveBeenCalledWith("https://zilfu.app/api");
  expect($fetch).not.toHaveBeenCalled();
});

/** Unlike the terminal snippets, this one is going into a file someone commits. */
it("keeps the key out of the SDK snippet", async () => {
  const user = renderContent();

  await user.click(screen.getByRole("button", { name: "Copy SDK example" }));

  const [copied] = writeText.mock.lastCall as unknown as [string];

  expect(copied).toContain('baseUrl: "https://zilfu.app/api"');
  expect(copied).toContain("process.env.ZILFU_TOKEN");
  expect(copied).not.toContain(KEY);
  expect($fetch).not.toHaveBeenCalled();
});

it("folds extra tokens away behind a disclosure", async () => {
  const user = renderContent([{ id: 2, name: "CI" }]);

  expect(screen.queryByLabelText("Token Name")).not.toBeInTheDocument();
  expect(screen.queryByText("CI")).not.toBeInTheDocument();

  await user.click(screen.getByRole("button", { name: /Additional tokens/ }));

  expect(screen.getByLabelText("Token Name")).toBeInTheDocument();
  expect(screen.getByText("CI")).toBeInTheDocument();
});
