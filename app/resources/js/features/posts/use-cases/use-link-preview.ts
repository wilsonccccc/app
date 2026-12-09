import { useEffect, useRef, useState } from "react";
import { $fetch } from "@/shared/lib/api";
import { firstUrl, isPreviewable } from "../domain/link-preview";

export type LinkPreview = {
  url: string;
  title: string | null;
  description: string | null;
  image: string | null;
  site_name: string | null;
};

const DEBOUNCE_MS = 800;

/**
 * Resolves the first URL in the composer body into an Open Graph card, the way
 * the platforms unfurl it.
 *
 * Editing a URL that is already on screen is the case worth designing for: it
 * walks through a string of intermediate addresses, and answering each one
 * would both flash the card and burn the endpoint's per-minute budget. Three
 * things keep that quiet — incomplete hostnames never leave the client, every
 * answer is remembered for the life of the composer, and the card already
 * showing stays put until its replacement arrives.
 */
export function useLinkPreview(content: string) {
  const url = firstUrl(content);
  const target = url !== null && isPreviewable(url) ? url : null;

  /**
   * URL to card for this composing session, `null` included: a page with no
   * card is an answer worth keeping, or backspacing over it asks again.
   */
  const answered = useRef(new Map<string, LinkPreview | null>());
  const [preview, setPreview] = useState<LinkPreview | null>(null);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (target === null) {
      setPreview(null);
      setLoading(false);

      return;
    }

    if (answered.current.has(target)) {
      setPreview(answered.current.get(target) ?? null);
      setLoading(false);

      return;
    }

    const controller = new AbortController();

    setLoading(true);

    const timer = setTimeout(() => {
      $fetch<{ preview: LinkPreview | null }>("/link-preview", {
        query: { url: target },
        signal: controller.signal,
      })
        .then((response) => {
          answered.current.set(target, response.preview);
          setPreview(response.preview);
        })
        .catch(() => {
          if (!controller.signal.aborted) {
            setPreview(null);
          }
        })
        .finally(() => {
          if (!controller.signal.aborted) {
            setLoading(false);
          }
        });
    }, DEBOUNCE_MS);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [target]);

  return {
    preview,
    /** Only ever a first impression — a card on screen is never swapped for a skeleton. */
    loading: loading && preview === null,
  };
}
