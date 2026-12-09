import { createContext, useContext } from "react";

export interface ConfirmationRequest {
  /** The question itself, which becomes the dialog's title. Keep it short. */
  message: string;
  /** What the reader needs to know before answering, if the question alone isn't enough. */
  description?: string;
  /** Verb for the answering button — "Delete", "Leave". Defaults to "Continue". */
  confirmLabel?: string;
  /**
   * Marks an ask that takes something away, which paints the answering button
   * destructive so it cannot be mistaken for the harmless one beside it.
   */
  destructive?: boolean;
}

export type Confirm = (request: ConfirmationRequest) => Promise<boolean>;

export const ConfirmationContext = createContext<Confirm | null>(null);

/**
 * Ask the reader a yes/no question and wait for the answer.
 *
 * Reads like `window.confirm` — `if (await confirm({ message }))` — but is
 * answered in an in-app dialog. The promise resolves false for every way of
 * declining, including dismissing the dialog rather than answering it.
 *
 * Requires `ConfirmationProvider` above it, which the app root mounts once.
 */
export function useConfirmation() {
  const confirm = useContext(ConfirmationContext);

  if (!confirm) {
    throw new Error("useConfirmation must be used within a ConfirmationProvider");
  }

  return { confirm };
}
