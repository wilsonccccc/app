import { useChat } from "@ai-sdk/react";
import { DefaultChatTransport, lastAssistantMessageIsCompleteWithApprovalResponses } from "ai";
import { useCallback, useMemo } from "react";
import { xsrfToken } from "@/shared/lib/api";
import type { ChatMedia, ChatMessage } from "../types";

/**
 * How much of the conversation is sent. Older turns are left out rather than
 * letting a long chat grow until the server refuses it.
 */
const MAX_SENT = 60;

/** The error a refused request is turned into, so the page can tell why. */
export class AssistantRequestError extends Error {
  constructor(public status: number) {
    super(`The assistant request failed with status ${status}.`);
  }
}

/** The newest messages, starting at one the person wrote so no turn is cut in half. */
export function recentMessages(messages: ChatMessage[]): ChatMessage[] {
  const recent = messages.slice(-MAX_SENT);

  const start = recent.findIndex((message) => {
    return message.role === "user";
  });

  return start > 0 ? recent.slice(start) : recent;
}

/**
 * The conversation, held in the page and nowhere else: leaving or reloading
 * the page ends it. `useChat` sends the whole of it with each message, tool
 * calls and their results included, since the server keeps none.
 */
export function useAssistantChat() {
  const transport = useMemo(() => {
    return new DefaultChatTransport<ChatMessage>({
      api: "/assistant/messages",
      headers: () => {
        return {
          // JSON first, so a refused request comes back as an error rather
          // than as a redirect to a page.
          Accept: "application/json, text/event-stream",
          "X-Requested-With": "XMLHttpRequest",
          "X-XSRF-TOKEN": xsrfToken() ?? "",
        };
      },
      prepareSendMessagesRequest: ({ messages }) => {
        return { body: { messages: recentMessages(messages) } };
      },
      fetch: async (input, init) => {
        const response = await fetch(input, init);

        if (!response.ok) {
          throw new AssistantRequestError(response.status);
        }

        return response;
      },
    });
  }, []);

  const chat = useChat<ChatMessage>({
    transport,
    // Answering a confirmation card is the whole reply: send it on its own
    // rather than waiting for the person to type something.
    sendAutomaticallyWhen: lastAssistantMessageIsCompleteWithApprovalResponses,
  });

  const { sendMessage, setMessages, stop, addToolApprovalResponse } = chat;

  const send = useCallback(
    (text: string, media: ChatMedia[] = []) => {
      void sendMessage({ text, metadata: media.length > 0 ? { media } : undefined });
    },
    [sendMessage],
  );

  const decide = useCallback(
    (id: string, approved: boolean) => {
      void addToolApprovalResponse({ id, approved });
    },
    [addToolApprovalResponse],
  );

  const reset = useCallback(() => {
    void stop();
    setMessages([]);
  }, [setMessages, stop]);

  return {
    messages: chat.messages,
    pending: chat.status === "submitted" || chat.status === "streaming",
    error: chat.error,
    send,
    decide,
    stop,
    reset,
  };
}
