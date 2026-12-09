import { telemetryConfig } from "./telemetry-config";

/**
 * Support chat (Crisp), run without its floating launcher.
 *
 * Every bottom edge of the app is already spoken for: the primary action of
 * each right-hand sheet sits bottom-right (compose, reply, media picker),
 * toasts own bottom-centre, the account menu owns bottom-left, and the consent
 * bar spans the lot. A bubble has nowhere to land that isn't on top of
 * something someone is trying to click — so there is no bubble. Support is a
 * sidebar row (nav-support.tsx) and the widget appears only once it is asked
 * for.
 *
 * The client still loads on boot rather than on first click, because a hidden
 * launcher has to be able to come back on its own: an operator answering after
 * the user has moved on would otherwise be silent.
 *
 * Not consent-gated. Crisp's deferred-session setting means it stores nothing
 * until the chat is opened — a service the user has explicitly asked for.
 */

type CrispSdk = (typeof import("crisp-sdk-web"))["Crisp"];

let loading: Promise<CrispSdk> | null = null;

function websiteId(): string {
  return telemetryConfig().crispWebsiteId ?? "";
}

/**
 * Whether there is a support chat to reach at all. False in any environment
 * without a Crisp id, where the sidebar row would be a button that does
 * nothing.
 */
export function isSupportChatEnabled(): boolean {
  return websiteId() !== "";
}

/** The SDK is heavy and third-party: keep it out of the entry chunk. */
function sdk(): Promise<CrispSdk> {
  loading ??= import("crisp-sdk-web").then(({ Crisp }) => {
    return Crisp;
  });

  return loading;
}

export async function bootSupportChat(): Promise<void> {
  const id = websiteId();

  if (id === "") {
    return;
  }

  const Crisp = await sdk();

  Crisp.configure(id);
  Crisp.chat.hide();

  // Hiding the launcher means nothing else can announce a reply, so the two
  // cases that need announcing bring it back themselves: an answer arriving
  // now, and one that arrived while the user was away.
  Crisp.message.onMessageReceived(() => {
    return Crisp.chat.show();
  });
  Crisp.session.onLoaded(() => {
    if (Crisp.chat.unreadCount() > 0) {
      Crisp.chat.show();
    }
  });

  // Closing the conversation puts the whole thing away again, launcher
  // included — otherwise the bubble outlives the reason it appeared.
  Crisp.chat.onChatClosed(() => {
    return Crisp.chat.hide();
  });
}

export async function openSupportChat(): Promise<void> {
  if (websiteId() === "") {
    return;
  }

  const Crisp = await sdk();

  Crisp.chat.show();
  Crisp.chat.open();
}
