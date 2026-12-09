import { afterEach, describe, expect, it, vi } from "vitest";

const setUser = vi.fn();

vi.mock("@sentry/react", () => {
  return {
    setUser: (...args: unknown[]) => {
      return setUser(...args);
    },
  };
});

/** Fresh module state per test: the last-seen id lives at module scope. */
async function load() {
  vi.resetModules();
  const { syncSentryIdentity } = await import("./sentry-identity");

  return syncSentryIdentity;
}

afterEach(() => {
  setUser.mockClear();
});

describe("syncSentryIdentity", () => {
  it("attaches the account id, and nothing else about the account", async () => {
    const sync = await load();

    sync({ auth: { user: { id: 42, email: "someone@example.com", name: "Someone" } } });

    expect(setUser).toHaveBeenCalledWith({ id: "42" });
  });

  it("clears the identity on sign-out", async () => {
    const sync = await load();

    sync({ auth: { user: { id: 42 } } });
    sync({ auth: { user: null } });

    expect(setUser).toHaveBeenLastCalledWith(null);
  });

  it("leaves the identity alone for responses that share no auth prop", async () => {
    const sync = await load();

    sync({ auth: { user: { id: 42 } } });
    setUser.mockClear();

    sync({ flash: { success: "Saved" } });

    expect(setUser).not.toHaveBeenCalled();
  });

  it("only calls out when the account actually changes", async () => {
    const sync = await load();

    sync({ auth: { user: { id: 42 } } });
    sync({ auth: { user: { id: 42 } } });
    sync({ auth: { user: { id: 7 } } });

    expect(setUser.mock.calls).toEqual([[{ id: "42" }], [{ id: "7" }]]);
  });

  it("treats a signed-out visitor as no identity at all", async () => {
    const sync = await load();

    sync({ auth: { user: null } });

    expect(setUser).not.toHaveBeenCalled();
  });
});
