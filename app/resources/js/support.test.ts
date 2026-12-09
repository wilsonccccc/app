// @vitest-environment jsdom

import { afterEach, beforeEach, expect, it, vi } from "vitest";

const { Crisp } = vi.hoisted(() => {
  return {
    Crisp: {
      configure: vi.fn(),
      chat: {
        show: vi.fn(),
        hide: vi.fn(),
        open: vi.fn(),
        unreadCount: vi.fn(() => {
          return 0;
        }),
        onChatClosed: vi.fn(),
      },
      message: { onMessageReceived: vi.fn() },
      session: { onLoaded: vi.fn() },
    },
  };
});

vi.mock("crisp-sdk-web", () => {
  return { Crisp };
});

beforeEach(() => {
  vi.stubGlobal("__ZILFU_TELEMETRY__", { crispWebsiteId: "website-id" });
  // The SDK promise is cached per module instance, so each test gets its own.
  vi.resetModules();
});

afterEach(() => {
  vi.unstubAllGlobals();
  vi.clearAllMocks();
});

async function boot() {
  const support = await import("./support");

  await support.bootSupportChat();

  return support;
}

/** The callback Crisp was handed for one of its events. */
function handlerOf(spy: { mock: { calls: unknown[][] } }): () => void {
  return spy.mock.calls[0][0] as () => void;
}

it("loads the chat with its launcher hidden", async () => {
  await boot();

  expect(Crisp.configure).toHaveBeenCalledWith("website-id");
  expect(Crisp.chat.hide).toHaveBeenCalled();
  expect(Crisp.chat.show).not.toHaveBeenCalled();
});

it("shows the chat on request", async () => {
  const { openSupportChat } = await boot();

  await openSupportChat();

  expect(Crisp.chat.show).toHaveBeenCalled();
  expect(Crisp.chat.open).toHaveBeenCalled();
});

it("brings the launcher back when an operator replies", async () => {
  await boot();
  handlerOf(Crisp.message.onMessageReceived)();

  expect(Crisp.chat.show).toHaveBeenCalled();
});

it("brings the launcher back for a reply that landed while the user was away", async () => {
  Crisp.chat.unreadCount.mockReturnValue(2);
  await boot();
  handlerOf(Crisp.session.onLoaded)();

  expect(Crisp.chat.show).toHaveBeenCalled();
});

it("leaves the launcher hidden when the session has nothing waiting", async () => {
  Crisp.chat.unreadCount.mockReturnValue(0);
  await boot();
  handlerOf(Crisp.session.onLoaded)();

  expect(Crisp.chat.show).not.toHaveBeenCalled();
});

it("puts the launcher away again once the conversation is closed", async () => {
  const { openSupportChat } = await boot();

  await openSupportChat();
  Crisp.chat.hide.mockClear();

  handlerOf(Crisp.chat.onChatClosed)();

  expect(Crisp.chat.hide).toHaveBeenCalled();
});

it("stays out of the way entirely without a website id", async () => {
  vi.stubGlobal("__ZILFU_TELEMETRY__", { crispWebsiteId: null });

  const support = await import("./support");

  await support.bootSupportChat();
  await support.openSupportChat();

  expect(support.isSupportChatEnabled()).toBe(false);
  expect(Crisp.configure).not.toHaveBeenCalled();
  expect(Crisp.chat.open).not.toHaveBeenCalled();
});
