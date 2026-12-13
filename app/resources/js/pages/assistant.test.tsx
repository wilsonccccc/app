// @vitest-environment jsdom
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import type { Account } from "@/shared/types";
import Assistant from "./assistant";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const fetchMock = vi.fn<typeof fetch>();

const account = { id: 7, social: "threads", display_name: "Demo Threads" } as Account;

let answers = 0;

/**
 * Answer the next request with these stream parts, as the server would send
 * them. An answer to a confirmation continues the message that asked for it.
 */
function answerWith(parts: Record<string, unknown>[], continues = false) {
  const body = [
    { type: "start", messageId: `a${continues ? answers : ++answers}` },
    ...parts,
    { type: "finish" },
  ]
    .map((part) => {
      return `data: ${JSON.stringify(part)}\n\n`;
    })
    .join("");

  fetchMock.mockResolvedValueOnce(
    new Response(`${body}data: [DONE]\n\n`, {
      headers: { "Content-Type": "text/event-stream", "x-vercel-ai-ui-message-stream": "v1" },
    }),
  );
}

function text(value: string): Record<string, unknown>[] {
  return [
    { type: "text-start", id: "t1" },
    { type: "text-delta", id: "t1", delta: value },
    { type: "text-end", id: "t1" },
  ];
}

/** A post the assistant wants to publish, stopped for confirmation. */
const awaitingConfirmation = [
  {
    type: "tool-input-available",
    toolCallId: "call_1",
    toolName: "create-posts-tool",
    input: {
      space_id: 1,
      items: [{ account_id: 7, social: "threads", main: { content: "Hello world" } }],
    },
  },
  { type: "tool-approval-request", toolCallId: "call_1", approvalId: "call_1" },
];

/** The conversation the page sent with its nth request. */
function sent(call: number) {
  return JSON.parse(fetchMock.mock.calls[call][1]?.body as string).messages;
}

function renderPage() {
  render(<Assistant enabled accounts={{ data: [account] }} timezone="UTC" space_id={1} />);
}

async function say(message: string) {
  await userEvent.type(screen.getByLabelText("Message"), `${message}{Enter}`);
}

beforeEach(() => {
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});

afterEach(() => {
  vi.unstubAllGlobals();
});

it("explains what turns the assistant on when the server has no key", () => {
  render(<Assistant enabled={false} accounts={{ data: [] }} timezone="UTC" space_id={1} />);

  expect(screen.getByText("The assistant is not set up")).toBeInTheDocument();
  expect(screen.getByText("ANTHROPIC_API_KEY")).toBeInTheDocument();
  expect(screen.queryByLabelText("Message")).not.toBeInTheDocument();
});

it("sends a message and shows the answer with the tools it ran", async () => {
  answerWith([
    { type: "tool-input-available", toolCallId: "c1", toolName: "list-accounts-tool", input: {} },
    { type: "tool-output-available", toolCallId: "c1", output: "{}" },
    ...text("You have one account."),
  ]);

  renderPage();
  await say("Which accounts do I have?");

  expect(await screen.findByText("You have one account.")).toBeInTheDocument();
  expect(screen.getByText("Which accounts do I have?")).toBeInTheDocument();
  expect(screen.getByText("Looking up your accounts")).toBeInTheDocument();
  expect(fetchMock.mock.calls[0][0]).toBe("/assistant/messages");
  expect(sent(0)).toMatchObject([
    { role: "user", parts: [{ type: "text", text: "Which accounts do I have?" }] },
  ]);
});

it("sends the earlier turns, tool results included, with the next message", async () => {
  answerWith([
    { type: "tool-input-available", toolCallId: "c1", toolName: "list-accounts-tool", input: {} },
    { type: "tool-output-available", toolCallId: "c1", output: "{}" },
    ...text("First answer"),
  ]);
  answerWith(text("Second answer"));

  renderPage();
  await say("First");
  await screen.findByText("First answer");
  await say("Second");
  await screen.findByText("Second answer");

  expect(sent(1)).toMatchObject([
    { role: "user" },
    {
      role: "assistant",
      parts: expect.arrayContaining([
        expect.objectContaining({ toolCallId: "c1", state: "output-available", output: "{}" }),
      ]),
    },
    { role: "user", parts: [{ type: "text", text: "Second" }] },
  ]);
});

it("shows the post and waits for the person before it is published", async () => {
  answerWith(awaitingConfirmation);
  answerWith(
    [{ type: "tool-output-available", toolCallId: "call_1", output: "{}" }, ...text("Published.")],
    true,
  );

  renderPage();
  await say("Post hello world");

  const card = await screen.findByRole("region", { name: "Confirm publishing" });

  expect(within(card).getByText("Hello world")).toBeInTheDocument();
  expect(within(card).getByText("Demo Threads · threads")).toBeInTheDocument();
  expect(fetchMock).toHaveBeenCalledTimes(1);

  await userEvent.click(within(card).getByRole("button", { name: "Publish" }));

  expect(await screen.findByText("Published.")).toBeInTheDocument();
  expect(sent(1)[1].parts).toEqual(
    expect.arrayContaining([
      expect.objectContaining({
        toolCallId: "call_1",
        approval: expect.objectContaining({ approved: true }),
      }),
    ]),
  );
});

it("sends the refusal when the person cancels", async () => {
  answerWith(awaitingConfirmation);
  answerWith(
    [{ type: "tool-output-denied", toolCallId: "call_1" }, ...text("What should I change?")],
    true,
  );

  renderPage();
  await say("Post hello world");
  await userEvent.click(await screen.findByRole("button", { name: "Cancel" }));

  expect(await screen.findByText("Cancelled, nothing was posted")).toBeInTheDocument();
  expect(sent(1)[1].parts).toEqual(
    expect.arrayContaining([
      expect.objectContaining({ approval: expect.objectContaining({ approved: false }) }),
    ]),
  );
});

it("names the time a scheduled post goes out, in the space's timezone", async () => {
  answerWith([
    {
      ...awaitingConfirmation[0],
      input: { ...(awaitingConfirmation[0].input as object), at: Date.UTC(2030, 0, 15, 9, 30) },
    },
    awaitingConfirmation[1],
  ]);

  renderPage();
  await say("Schedule it");

  const card = await screen.findByRole("region", { name: "Confirm scheduling" });

  expect(within(card).getByText(/Jan 15, 2030, 9:30\sAM \(UTC\)/)).toBeInTheDocument();
  expect(within(card).getByRole("button", { name: "Schedule" })).toBeInTheDocument();
});

it("shows every reply, setting and the space the person is agreeing to", async () => {
  answerWith([
    {
      ...awaitingConfirmation[0],
      input: {
        space_id: 2,
        items: [
          {
            account_id: 7,
            social: "threads",
            main: { content: "Hello world" },
            children: [{ content: "And one more thing" }],
            metadata: { privacy_status: "public", made_for_kids: false },
          },
        ],
      },
    },
    awaitingConfirmation[1],
  ]);

  renderPage();
  await say("Post a thread");

  const card = await screen.findByRole("region", { name: "Confirm publishing" });

  expect(within(card).getByText("And one more thing")).toBeInTheDocument();
  expect(within(card).getByText("Who can see it")).toBeInTheDocument();
  expect(within(card).getByText("public")).toBeInTheDocument();
  expect(within(card).getByText("Made for kids")).toBeInTheDocument();
  expect(within(card).getByText(/another space/)).toBeInTheDocument();
});

it("retires a confirmation once the person has moved on from it", async () => {
  answerWith(awaitingConfirmation);
  answerWith(text("Sure, what instead?"));

  renderPage();
  await say("Post hello world");
  await screen.findByRole("region", { name: "Confirm publishing" });
  await say("Actually, wait");
  await screen.findByText("Sure, what instead?");

  expect(screen.queryByRole("button", { name: "Publish" })).not.toBeInTheDocument();
  expect(screen.getByText("Cancelled, nothing was posted")).toBeInTheDocument();
});

it("tells the person to start over when the chat itself is refused", async () => {
  fetchMock.mockResolvedValueOnce(new Response("{}", { status: 422 }));

  renderPage();
  await say("Hello");

  expect(await screen.findByRole("alert")).toHaveTextContent("Start a new chat");
});

it("says so when the answer fails", async () => {
  fetchMock.mockResolvedValueOnce(new Response("Too Many Requests", { status: 429 }));

  renderPage();
  await say("Hello");

  expect(await screen.findByRole("alert")).toHaveTextContent("too quickly");
});

it("clears the conversation on a new chat", async () => {
  answerWith(text("An answer"));

  renderPage();
  await say("Hello");
  await screen.findByText("An answer");
  await userEvent.click(screen.getByRole("button", { name: "New chat" }));

  await waitFor(() => {
    expect(screen.queryByText("An answer")).not.toBeInTheDocument();
  });
  expect(screen.getByText("What would you like to do?")).toBeInTheDocument();
});
