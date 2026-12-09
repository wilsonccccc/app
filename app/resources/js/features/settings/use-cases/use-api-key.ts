import { router } from "@inertiajs/react";
import { useState } from "react";
import { toast } from "sonner";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import { $fetch } from "@/shared/lib/api";
import type { ApiKey } from "../types";

/** What `/api-tokens/reveal` and `/api-tokens/rotate` both answer with. */
type KeyPayload = ApiKey & { value: string };

/**
 * Stands in wherever a key is expected but none can be shown: an account that
 * somehow has none, or one whose stored plaintext will not decrypt. Reads as an
 * instruction in the setup snippets, which is the only place it can be copied.
 */
const PLACEHOLDER = "<your-api-key>";

/**
 * The account's API key, as the screen needs it: masked until asked, fetched
 * once, then held for the life of the page so every later copy is instant.
 *
 * The key is deliberately absent from the page props — it arrives only when
 * someone reveals or copies it, so a settings visit does not put a live
 * credential in the page's HTML.
 *
 * `initial` is null for an account that has no key on record. Signup mints one
 * and a migration backfilled the rest, so this is the case neither reached —
 * reading the key mints it, which is what makes the null recoverable.
 */
export function useApiKey(initial: ApiKey | null) {
  const { confirm } = useConfirmation();
  const [key, setKey] = useState(initial);
  const [value, setValue] = useState<string | null>(null);
  const [revealed, setRevealed] = useState(false);
  const [busy, setBusy] = useState(false);

  /** The plaintext, fetching it the first time anything asks. */
  const resolve = async (): Promise<string> => {
    if (value) {
      return value;
    }

    setBusy(true);
    try {
      const payload = await $fetch<KeyPayload>("/api-tokens/reveal", { method: "POST" });

      setValue(payload.value);
      /** Carries the record too, so an account that had none now shows one. */
      setKey({
        id: payload.id,
        masked: payload.masked,
        created_at: payload.created_at,
        last_used_at: payload.last_used_at,
      });

      return payload.value;
    } finally {
      setBusy(false);
    }
  };

  const toggle = async () => {
    if (revealed) {
      setRevealed(false);

      return;
    }

    try {
      await resolve();
      setRevealed(true);
    } catch {
      toast.error("Could not read your API key. Reload and try again.");
    }
  };

  /**
   * Copy fetches first when the key is still masked, so the clipboard write
   * trails the click by a round trip. Revealing on the way through means a
   * browser that refuses the late write still leaves the key on screen to
   * select by hand, rather than failing silently.
   */
  const copy = async (
    build: (key: string) => string = (plainKey) => {
      return plainKey;
    },
  ) => {
    try {
      const plain = await resolve();

      setRevealed(true);
      await navigator.clipboard.writeText(build(plain));

      return true;
    } catch {
      toast.error("Could not copy. The key is shown above — copy it by hand.");

      return false;
    }
  };

  const rotate = async () => {
    const ok = await confirm({
      message: "Rotate your API key?",
      description:
        "Every agent, script, and CLI login using the current key stops working immediately. Tokens you created separately are unaffected.",
      confirmLabel: "Rotate key",
      destructive: true,
    });

    if (!ok) {
      return;
    }

    setBusy(true);
    try {
      const payload = await $fetch<KeyPayload>("/api-tokens/rotate", { method: "POST" });

      setKey({
        id: payload.id,
        masked: payload.masked,
        created_at: payload.created_at,
        last_used_at: payload.last_used_at,
      });
      setValue(payload.value);
      setRevealed(true);
      /** The list of other tokens is untouched, but its `apiKey` prop is now stale. */
      router.reload({ only: ["apiKey", "settings_panel"] });
      toast.success("New API key. Copy it into anything that was using the old one.");
    } catch {
      toast.error("Could not rotate your API key. Try again.");
    } finally {
      setBusy(false);
    }
  };

  return {
    /** Masked or plaintext, whichever the reader has asked for. */
    display: (revealed && value ? value : key?.masked) ?? PLACEHOLDER,
    key,
    revealed,
    busy,
    toggle,
    copy,
    rotate,
  };
}

export type ApiKeyState = ReturnType<typeof useApiKey>;
