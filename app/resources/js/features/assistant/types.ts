import type { UIMessage } from "ai";

export type ChatMedia = { url: string; type: "image" | "video"; name: string | null };

/**
 * A chat message as `useChat` holds it. Attachments ride in the metadata:
 * the server turns them into the URLs the model hands to the post tool.
 */
export type ChatMessage = UIMessage<{ media?: ChatMedia[] }>;

/** The arguments of the post tool, as far as the confirmation card reads them. */
export type PostToolInput = {
  space_id?: number;
  /** When to publish, in milliseconds. Absent means now. */
  at?: number;
  items?: {
    account_id?: number;
    social?: string;
    main?: { content?: string; media?: { url: string; type: string }[] };
    children?: { content?: string; media?: { url: string; type: string }[] }[];
    /** Per-platform settings, such as who can see the post. */
    metadata?: Record<string, string | number | boolean | null>;
  }[];
};
