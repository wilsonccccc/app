import { describe, expect, it } from "vitest";
import type { Account } from "@/shared/types";
import {
  composerErrorsFromForm,
  composerErrorsFromResponse,
  composerMarks,
  visibleComposerIssues,
} from "./composer-errors";

function account(id: number, handler: string, social = "threads"): Account {
  return {
    id,
    social,
    display_name: handler,
    handler,
    avatar: null,
    is_active: true,
    disconnected_at: null,
  } as Account;
}

const alpha = account(1, "alpha");
const beta = account(2, "beta", "x");

/** The 422 a rejected save arrives as: a thrown error carrying Laravel's body. */
function rejection(errors: Record<string, string[]>) {
  return Object.assign(new Error("Unprocessable Content"), {
    status: 422,
    data: { message: "Unprocessable Content", errors },
  });
}

/** `abort(422, '…')` — a refusal Laravel sends with no validation bag at all. */
function refusal(message: string) {
  return Object.assign(new Error(message), { status: 422, data: { message } });
}

const messages = (errors: { issues: { message: string }[] } | null) => {
  return errors?.issues.map((issue) => {
    return issue.message;
  });
};

describe("composerErrorsFromForm", () => {
  /**
   * App\Rules\YouTubePostShape answers on `items.N.social`, which is not a
   * field anyone can see — without the banner a rejected submit says nothing.
   */
  it("collects a shape refusal into the banner", () => {
    expect(
      messages(composerErrorsFromForm({ "items.0.social": "A YouTube post needs a video." })),
    ).toEqual(["A YouTube post needs a video."]);
  });

  /**
   * The property the whole normaliser exists for. Routing was an allowlist, so
   * every key outside it was dropped on the floor — `items.0.metadata.link`, a
   * real `nullable|url` rule, made a mistyped Pinterest link a submit that did
   * nothing and said nothing. A field is a bonus now; a line is guaranteed.
   */
  it("still explains a key it has no field for", () => {
    const errors = composerErrorsFromForm({
      "items.0.metadata.category_id": "The category id format is invalid.",
    });

    expect(messages(errors)).toEqual(["The category id format is invalid."]);
    expect(errors.issues[0].field).toBeUndefined();
  });

  /**
   * Every key CreatePostsRules can answer on. The count is the assertion:
   * nothing may be dropped, and nothing may be reported twice.
   */
  it("gives every key the create rules can produce exactly one line", () => {
    const keys = [
      "space_id",
      "at",
      "is_draft",
      "items",
      "items.0.account_id",
      "items.0.social",
      "items.0.main.content",
      "items.0.main.media",
      "items.0.main.media.0.url",
      "items.0.main.media.0.type",
      "items.0.metadata",
      "items.0.metadata.topic_tag",
      "items.0.metadata.post_type",
      "items.0.metadata.link",
      "items.0.metadata.privacy_level",
      "items.0.metadata.board_id",
      "items.0.metadata.title",
      "items.0.metadata.cover_image_url",
      "items.0.metadata.privacy_status",
      "items.0.metadata.category_id",
      "comment",
      "comment.content",
      "comment.delay_minutes",
    ];

    const bag = Object.fromEntries(
      keys.map((key, index) => {
        return [key, `refusal ${index}`];
      }),
    );

    expect(composerErrorsFromForm(bag).issues).toHaveLength(keys.length);
  });

  it("marks the controls it does recognise", () => {
    const errors = composerErrorsFromForm({
      "items.0.account_id": "Account not found.",
      "items.0.main.content": "Too long.",
      "items.0.main.media.0.type": "Video only.",
      "items.0.metadata.title": "A title is required.",
      "items.0.metadata.topic_tag": "Unknown topic.",
      "items.0.metadata.link": "Not a URL.",
      "comment.content": "Too long.",
      at: "Pick a time.",
    });

    expect(
      errors.issues.map((issue) => {
        return issue.field;
      }),
    ).toEqual(["account", "content", "media", "title", "topicTag", "link", "comment", "at"]);
  });

  /** Two accounts refused for the same reason is one thing to say, not two. */
  it("says an identical refusal once, naming everyone it is about", () => {
    const errors = composerErrorsFromForm(
      {
        "items.0.social": "A YouTube post needs a video.",
        "items.1.social": "A YouTube post needs a video.",
      },
      [alpha, beta],
    );

    expect(messages(errors)).toEqual(["@alpha, @beta — A YouTube post needs a video."]);
    expect(errors.issues[0].accountIds).toEqual(["1", "2"]);
  });

  /** Nothing to disambiguate on a single-account post; the prefix is noise. */
  it("leaves the handle off when the post goes to one account", () => {
    expect(
      messages(composerErrorsFromForm({ "items.0.main.content": "Too long." }, [alpha])),
    ).toEqual(["Too long."]);
  });

  /**
   * Ids, not the index the server keyed. The index only means anything against
   * the roster that was submitted, and the writer can change the selection
   * while the refusal is still on screen.
   */
  it("resolves the submitted index to the account it was about", () => {
    const errors = composerErrorsFromForm({ "items.1.main.content": "Too long for X." }, [
      alpha,
      beta,
    ]);

    expect(errors.issues[0].accountIds).toEqual(["2"]);
    expect(errors.issues[0].message).toBe("@beta — Too long for X.");
  });

  /** A refusal from a payload we have no roster for is still worth printing. */
  it("keeps an indexed refusal it cannot attribute to anyone", () => {
    const errors = composerErrorsFromForm({ "items.3.main.content": "Too long." });

    expect(messages(errors)).toEqual(["Too long."]);
    expect(errors.issues[0].accountIds).toEqual([]);
  });

  /** The client's own "pick an account" refusal is keyed plainly as `items`. */
  it("routes the plain items refusal to the account picker", () => {
    const errors = composerErrorsFromForm({ items: "Select at least one account." });

    expect(errors.issues[0].field).toBe("account");
  });

  it("finds no refusals in an empty bag", () => {
    expect(composerErrorsFromForm({})).toEqual({ issues: [] });
  });
});

describe("composerErrorsFromResponse", () => {
  /**
   * An empty bag counts as "not a validation failure". Reading it as one
   * stopped the spinner and showed nothing at all — the save had silently done
   * nothing.
   */
  it("refuses to explain a 422 whose bag came back empty", () => {
    expect(composerErrorsFromResponse(rejection({}))).toBeNull();
  });

  it("refuses to explain a failure that carries no bag and no message", () => {
    expect(composerErrorsFromResponse(new Error("Network request failed"))).toBeNull();
    expect(composerErrorsFromResponse(null)).toBeNull();
  });

  /**
   * `abort(422, '…')` is how the app raises every refusal a rule object cannot
   * express — the plan post quota, a comment on a network that takes none.
   * Reading only the bag turned all of them into "try again in a moment",
   * advice that could never work, and filed a Sentry issue for a business rule
   * behaving exactly as designed.
   */
  it("explains a refusal sent without a validation bag", () => {
    expect(
      messages(composerErrorsFromResponse(refusal("You've hit your plan's post limit."))),
    ).toEqual(["You've hit your plan's post limit."]);
  });

  it("leaves a non-422 failure to be reported as a failure", () => {
    expect(
      composerErrorsFromResponse(
        Object.assign(new Error("Server Error"), {
          status: 500,
          data: { message: "Server Error" },
        }),
      ),
    ).toBeNull();
  });

  /** The banner is the whole list now — media included. */
  it("puts a media refusal in the banner and marks the attachments", () => {
    const errors = composerErrorsFromResponse(
      rejection({ media: ["wide.jpg is 72MP, which is more than we can process."] }),
    );

    expect(messages(errors)).toEqual(["wide.jpg is 72MP, which is more than we can process."]);
    expect(errors?.issues[0].field).toBe("media");
  });

  it("marks the attachments for an indexed media refusal too", () => {
    expect(
      composerErrorsFromResponse(rejection({ "media.0.type": ["Video only."] }))?.issues[0].field,
    ).toBe("media");
  });

  /**
   * It used to be said twice — once in the banner and once under the field —
   * on the grounds that the field lived in a panel that was usually closed.
   * There is no panel: NetworkSettings renders inline.
   */
  it("reports a title refusal once, and marks its field", () => {
    const errors = composerErrorsFromResponse(
      rejection({ "metadata.title": ["A video title is required."] }),
    );

    expect(messages(errors)).toEqual(["A video title is required."]);
    expect(errors?.issues[0].field).toBe("title");
  });

  /**
   * The post endpoint and the comment endpoint both call the body `content`,
   * so a rejected follow-up comment would otherwise mark the post body and
   * leave the comment box looking fine.
   */
  it("reads the comment endpoint's keys against the comment box", () => {
    expect(
      composerErrorsFromResponse(rejection({ content: ["Too long."] }), { stage: "comment" })
        ?.issues[0].field,
    ).toBe("comment");

    expect(composerErrorsFromResponse(rejection({ content: ["Too long."] }))?.issues[0].field).toBe(
      "content",
    );
  });

  /** The same refusal reaches the same place whichever path submitted it. */
  it("agrees with the create path about where a refusal belongs", () => {
    const created = composerErrorsFromForm({ "items.0.metadata.link": "Not a URL." }, [alpha]);

    const updated = composerErrorsFromResponse(rejection({ "metadata.link": ["Not a URL."] }), {
      submitted: [alpha],
    });

    expect(messages(updated)).toEqual(messages(created));
    expect(updated?.issues[0].field).toBe(created.issues[0].field);
  });
});

describe("visibleComposerIssues", () => {
  /** Deselecting the account is the writer answering the refusal. */
  it("drops a refusal about an account that is no longer selected", () => {
    const { issues } = composerErrorsFromForm({ "items.1.main.content": "Too long for X." }, [
      alpha,
      beta,
    ]);

    expect(visibleComposerIssues(issues, ["1"])).toEqual([]);
    expect(visibleComposerIssues(issues, ["1", "2"])).toEqual(issues);
  });

  it("keeps a shared refusal about the accounts that stayed", () => {
    const { issues } = composerErrorsFromForm(
      {
        "items.0.social": "A YouTube post needs a video.",
        "items.1.social": "A YouTube post needs a video.",
      },
      [alpha, beta],
    );

    expect(visibleComposerIssues(issues, ["2"])[0].accountIds).toEqual(["2"]);
  });

  /** Filtering these would put the silent-failure bug straight back. */
  it("never drops a refusal that belongs to no account in particular", () => {
    const { issues } = composerErrorsFromForm({ at: "Pick a time." });

    expect(visibleComposerIssues(issues, [])).toEqual(issues);
  });
});

describe("composerMarks", () => {
  it("marks each account's own control, by id", () => {
    const { issues } = composerErrorsFromForm(
      { "items.1.metadata.title": "A title is required.", at: "Pick a time." },
      [alpha, beta],
    );

    const marks = composerMarks(issues);

    expect(marks.byAccount["2"].title).toBe(issues[0].id);
    expect(marks.byAccount["1"]).toBeUndefined();
    expect(marks.shared.at).toBe(issues[1].id);
    expect(marks.shared.title).toBeUndefined();
  });

  /** What a single-column layout reads: there is nowhere else to put a mark. */
  it("merges every mark into `any`", () => {
    const { issues } = composerErrorsFromForm({ "items.0.metadata.title": "Required." }, [alpha]);

    expect(composerMarks(issues).any.title).toBe(issues[0].id);
  });

  it("leaves a refusal it has no field for marking nothing", () => {
    const { issues } = composerErrorsFromForm({ "items.0.social": "Needs a video." }, [alpha]);

    expect(composerMarks(issues)).toEqual({ shared: {}, byAccount: {}, any: {} });
  });
});
