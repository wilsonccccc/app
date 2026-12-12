import { expect, it } from "vitest";
import type { ChatMessage } from "../types";
import { recentMessages } from "./use-assistant-chat";

function conversation(turns: number): ChatMessage[] {
  return Array.from({ length: turns * 2 }, (_, index) => {
    return { id: String(index), role: index % 2 === 0 ? "user" : "assistant", parts: [] };
  });
}

it("sends a short conversation whole", () => {
  expect(recentMessages(conversation(5))).toHaveLength(10);
});

it("leaves the oldest turns out of a long conversation", () => {
  const sent = recentMessages(conversation(50));

  expect(sent).toHaveLength(60);
  expect(sent.at(-1)?.id).toBe("99");
});

it("starts at a message the person wrote, never in the middle of a turn", () => {
  const messages = conversation(50).slice(0, -1);
  const sent = recentMessages(messages);

  expect(sent[0].role).toBe("user");
  expect(sent).toHaveLength(59);
});
