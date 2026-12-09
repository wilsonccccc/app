// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { Account, Space } from "@/shared/types";
import { formRequests, resetInertia, setFormErrors } from "@/test/inertia";
import { PostComposer } from "./post-composer";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const request = vi.hoisted(() => {
  return vi.fn();
});

vi.mock("@/shared/lib/api", () => {
  return { $fetch: request };
});

const space: Space = { id: 7, name: "Test space" };

function account(overrides: Partial<Account> = {}): Account {
  return {
    id: 1,
    social: "threads",
    display_name: "My Brand",
    handler: "brand",
    avatar: null,
    is_active: true,
    disconnected_at: null,
    ...overrides,
  } as Account;
}

/** The picker's toggles, by the label each one carries for assistive tech. */
/** When it goes out lives behind the send button's arrow. */
const CHOICE: Record<string, string> = {
  "Publish Now": "Publish now",
  Schedule: "Pick date & time",
  Slot: "Next slot",
  Draft: "Draft",
};

async function chooseMode(name: string) {
  await userEvent.click(screen.getByRole("button", { name: /^Choose when/ }));
  await userEvent.click(screen.getByRole("radio", { name: CHOICE[name] }));
}

const toggleFor = (name: string) => {
  return screen.getByRole("checkbox", { name: new RegExp(name) });
};

describe("PostComposer (create) account defaults", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
  });

  /**
   * `is_active` is never written false — a revoked connection is marked with
   * `disconnected_at` alone — so defaulting the selection on the flag would
   * silently aim every new post at a connection that fails at publish.
   */
  it("leaves a disconnected account unselected but allows deliberately selecting it", async () => {
    render(
      <PostComposer
        intent="create"
        open
        onOpenChange={() => {}}
        space={space}
        accounts={[
          account({ id: 1, display_name: "Live", handler: "live" }),
          account({
            id: 2,
            display_name: "Revoked",
            handler: "revoked",
            disconnected_at: "2026-08-01T00:00:00+00:00",
          }),
        ]}
      />,
    );

    expect(toggleFor("Live")).toHaveAttribute("aria-checked", "true");
    expect(toggleFor("Revoked")).toHaveAttribute("aria-checked", "false");
    await userEvent.click(toggleFor("Revoked"));
    expect(toggleFor("Revoked")).toHaveAttribute("aria-checked", "true");
  });
});

/**
 * App\Rules\YouTubePostShape hangs its refusals off `items.N.social`, which is
 * not a field anyone can see, so the composer collects them into a header
 * banner — the one surface in the sheet that needs no field to exist first.
 *
 * On a fan-out the line names the account it is about: the server keys these
 * by payload position, and a bare "needs a video" is unactionable when the
 * post is going to a YouTube channel and two other networks at once.
 */
describe("PostComposer (create) shape refusals", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
  });

  const REFUSAL = "A YouTube post needs a video.";
  /** Both accounts are selected by default, so the line names whose refusal it is. */
  const NAMED = `@channel — ${REFUSAL}`;

  async function submitAndBeRefused() {
    setFormErrors({ "items.0.social": REFUSAL });

    render(
      <PostComposer
        intent="create"
        open
        onOpenChange={() => {}}
        space={space}
        accounts={[
          account({ id: 1, display_name: "Channel", handler: "channel", social: "youtube" }),
          account({ id: 2, display_name: "Brand", handler: "brand" }),
        ]}
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Schedule" }));
  }

  it("shows the refusal at the top of the composer, naming the account", async () => {
    await submitAndBeRefused();

    expect(await screen.findByText(NAMED)).toBeInTheDocument();
  });

  /** A roster the refusal was never judged against invalidates it. */
  it("takes the banner down once an account is added", async () => {
    await submitAndBeRefused();

    expect(await screen.findByText(NAMED)).toBeInTheDocument();

    await userEvent.click(toggleFor("Brand"));
    await userEvent.click(toggleFor("Brand"));

    expect(screen.queryByText(NAMED)).not.toBeInTheDocument();
  });

  /**
   * Deselecting the refused account answers the refusal: the payload it was
   * keyed to is not the payload the next submit will send. It used to survive,
   * re-attributed by position to whichever account slid into that slot.
   */
  it("takes the refusal down when its own account is deselected", async () => {
    await submitAndBeRefused();

    expect(await screen.findByText(NAMED)).toBeInTheDocument();

    await userEvent.click(toggleFor("Channel"));

    expect(screen.queryByText(NAMED)).not.toBeInTheDocument();
  });

  /** Answering it in the field it is about takes the stale list down too. */
  it("takes the banner down once the writer starts fixing it", async () => {
    await submitAndBeRefused();

    expect(await screen.findByText(NAMED)).toBeInTheDocument();

    await userEvent.type(screen.getAllByPlaceholderText("What's on your mind?")[0], "a");

    expect(screen.queryByText(NAMED)).not.toBeInTheDocument();
  });
});

/**
 * The composer holds the shared body in plain state and assembles the payload
 * at submit time, so the wire shape is worth pinning: it is the only thing the
 * server actually sees, and nothing else asserts it.
 */
describe("PostComposer (create) payload", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
    request.mockResolvedValue({ data: [] });
  });

  async function submitWith(accounts: Account[], drive?: () => Promise<void>) {
    render(
      <PostComposer
        intent="create"
        open
        onOpenChange={() => {}}
        space={space}
        accounts={accounts}
      />,
    );

    await userEvent.type(screen.getAllByPlaceholderText("What's on your mind?")[0], "shared body");
    await drive?.();
    await userEvent.click(screen.getByRole("button", { name: "Schedule" }));

    return formRequests[0];
  }

  it("fans one body out to every selected account", async () => {
    const sent = await submitWith([
      account({ id: 1, display_name: "Alpha", handler: "alpha" }),
      account({ id: 2, social: "x", display_name: "Beta", handler: "beta" }),
    ]);

    expect(sent.method).toBe("post");
    expect(sent.url).toBe("/spaces/7/posts");
    expect(sent.data).toMatchObject({ space_id: 7, is_draft: false });
    expect(typeof sent.data.at).toBe("number");
    expect(sent.data.items).toEqual([
      { account_id: "1", social: "threads", main: { content: "shared body", media: [] } },
      { account_id: "2", social: "x", main: { content: "shared body", media: [] } },
    ]);
  });

  /** A customized account sends its own text; the rest still send the shared one. */
  it("lets a per-account override win over the shared body", async () => {
    const sent = await submitWith(
      [
        account({ id: 1, display_name: "Alpha", handler: "alpha" }),
        account({ id: 2, social: "x", display_name: "Beta", handler: "beta" }),
      ],
      async () => {
        // The account list beside the preview opens an account's own version.
        await userEvent.click(screen.getByRole("button", { name: /^Edit for Beta \(@beta\)/ }));

        const box = screen.getByRole("textbox", { name: "Text for Beta (@beta)" });

        await userEvent.clear(box);
        await userEvent.type(box, "just for Beta");
      },
    );

    expect(
      (sent.data.items as { main: { content: string } }[]).map((i) => {
        return i.main.content;
      }),
    ).toEqual(["shared body", "just for Beta"]);
  });

  /**
   * `metadata` is omitted rather than sent empty — a platform that wants
   * nothing should not have an empty object spoken on its behalf.
   */
  it("omits metadata and comment when there is nothing to say", async () => {
    const sent = await submitWith([account({ id: 1, social: "x", display_name: "Beta" })]);

    expect((sent.data.items as unknown[])[0]).not.toHaveProperty("metadata");
    expect(sent.data).not.toHaveProperty("comment");
  });

  /** A whitespace-only follow-up is no follow-up. */
  it("treats a blank follow-up comment as none at all", async () => {
    const sent = await submitWith([account({ id: 1 })], async () => {
      await userEvent.click(screen.getByRole("button", { name: "Add follow-up comment" }));
      await userEvent.type(screen.getByPlaceholderText("Add a comment with your link…"), "   ");
    });

    expect(sent.data).not.toHaveProperty("comment");
  });

  it("sends the follow-up comment with its delay when one is written", async () => {
    const sent = await submitWith([account({ id: 1 })], async () => {
      await userEvent.click(screen.getByRole("button", { name: "Add follow-up comment" }));
      await userEvent.type(
        screen.getByPlaceholderText("Add a comment with your link…"),
        "more here",
      );
    });

    expect(sent.data.comment).toEqual({ content: "more here", delay_minutes: 45 });
  });
});

/**
 * `computeAt` answers `undefined` for four different situations, and the server
 * can only read one of them: a non-draft with no `at` is publish-now by
 * definition (PostCreator::create), so it dispatches PublishPost on the spot.
 * A "when" that was asked for and never answered therefore has to be caught
 * here, or the post goes out to every selected account immediately under a
 * button that promised a schedule.
 */
describe("PostComposer (create) schedule", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
    request.mockResolvedValue({ data: [] });
  });

  async function compose() {
    render(
      <PostComposer
        intent="create"
        open
        onOpenChange={() => {}}
        space={space}
        accounts={[account({ id: 1, display_name: "Alpha", handler: "alpha" })]}
      />,
    );

    await userEvent.type(screen.getAllByPlaceholderText("What's on your mind?")[0], "body");
  }

  /** Leaving schedule mode clears the picker; coming back used to leave it cleared. */
  it("still aims at a moment after a trip through Publish Now", async () => {
    await compose();

    await chooseMode("Publish Now");
    await chooseMode("Schedule");
    await userEvent.click(screen.getByRole("button", { name: "Schedule" }));

    expect(formRequests).toHaveLength(1);
    expect(typeof formRequests[0].data.at).toBe("number");
    expect(formRequests[0].data.is_draft).toBe(false);
  });

  /** The other door into the same bug: slot mode with nothing to slot into. */
  it("refuses a slot post when the space has no posting times", async () => {
    await compose();

    await chooseMode("Slot");
    await userEvent.click(screen.getByRole("button", { name: "Schedule Slot" }));

    expect(await screen.findByText(/no posting times to slot this into/i)).toBeInTheDocument();
    expect(formRequests).toEqual([]);
  });

  /** Answering the refusal takes it down, the same as any other. */
  it("takes the refusal down once another mode is chosen", async () => {
    await compose();

    await chooseMode("Slot");
    await userEvent.click(screen.getByRole("button", { name: "Schedule Slot" }));

    expect(await screen.findByText(/no posting times to slot this into/i)).toBeInTheDocument();

    await chooseMode("Draft");
    await userEvent.click(screen.getByRole("button", { name: "Save Draft" }));

    expect(screen.queryByText(/no posting times to slot this into/i)).not.toBeInTheDocument();
    expect(formRequests).toHaveLength(1);
  });
});

describe("PostComposer (create) refusal marks", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
    request.mockResolvedValue({ data: [] });
  });

  /**
   * A fan-out refusal belongs to one account, and the avatars are keyed by id
   * for exactly that reason. Merging every account's mark into one lit the
   * whole row as invalid over a single bad item, which says nothing about
   * which account to fix.
   */
  it("marks only the account its refusal is about", async () => {
    setFormErrors({ "items.1.account_id": "Account not found." });

    render(
      <PostComposer
        intent="create"
        open
        onOpenChange={() => {}}
        space={space}
        accounts={[
          account({ id: 1, display_name: "Alpha", handler: "alpha" }),
          account({ id: 2, social: "x", display_name: "Beta", handler: "beta" }),
        ]}
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Schedule" }));

    expect(await screen.findByText(/@beta — Account not found\./)).toBeInTheDocument();
    expect(toggleFor("Beta")).toHaveAttribute("aria-invalid", "true");
    expect(toggleFor("Alpha")).not.toHaveAttribute("aria-invalid", "true");
  });

  /**
   * The refusal opens the section holding the control it is about — and lets
   * go of it again. Deriving the disclosure's open state from the mark meant a
   * click closed it and the next render reopened it, so the section could not
   * be put away until the banner cleared.
   */
  it("lets the follow-up comment section be closed while its refusal stands", async () => {
    setFormErrors({ "comment.content": "Write the follow-up comment, or remove it." });

    render(
      <PostComposer
        intent="create"
        open
        onOpenChange={() => {}}
        space={space}
        accounts={[account({ id: 1, display_name: "Alpha", handler: "alpha" })]}
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Schedule" }));

    expect(await screen.findByPlaceholderText("Add a comment with your link…")).toBeInTheDocument();

    await userEvent.click(screen.getByRole("button", { name: "Remove follow-up comment" }));

    expect(screen.queryByPlaceholderText("Add a comment with your link…")).not.toBeInTheDocument();
  });
});

/**
 * Pinterest cannot pin without a board, so the composer fetches them — once per
 * account. Asking for the whole selection on every change re-issued requests
 * already answered, and each late response raced the writer's own board choice
 * back into the payload.
 */
describe("PostComposer (create) board fetching", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
    request.mockResolvedValue({ data: [] });
  });

  it("does not ask again when the writer changes an unrelated account", async () => {
    render(
      <PostComposer
        intent="create"
        open
        onOpenChange={() => {}}
        space={space}
        accounts={[
          account({ id: 1, social: "pinterest", display_name: "Pins", handler: "pins" }),
          account({ id: 2, social: "x", display_name: "Beta", handler: "beta" }),
        ]}
      />,
    );

    const boardCalls = () => {
      return request.mock.calls.filter((call) => {
        return String(call[0]).endsWith("/accounts/1/boards");
      });
    };

    /** What opening the sheet costs; the selection below must add nothing to it. */
    const onOpen = boardCalls().length;

    await userEvent.click(toggleFor("Beta"));
    await userEvent.click(toggleFor("Beta"));

    expect(boardCalls()).toHaveLength(onOpen);
  });
});
