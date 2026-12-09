/** Trailing punctuation that ends a sentence rather than the URL inside it. */
const TRAILING_PUNCTUATION = /[.,;:!?)\]}'"]+$/;

/**
 * The first http(s) URL in the post body — the one the platforms unfurl when
 * a post carries several.
 */
export function firstUrl(content: string): string | null {
  const match = content.match(/https?:\/\/[^\s<>"']+/i);

  if (!match) {
    return null;
  }

  const url = match[0].replace(TRAILING_PUNCTUATION, "");

  return url.length > 0 ? url : null;
}

/**
 * Whether a URL is worth spending a request on yet.
 *
 * Someone typing a URL by hand passes through `https://ver`, `https://verc`
 * and so on, and every one of those is a well-formed URL that no server can
 * answer. Requiring a hostname that ends in a real TLD holds the fetch back
 * until the address could plausibly resolve.
 */
export function isPreviewable(url: string): boolean {
  try {
    const { protocol, hostname } = new URL(url);

    if (protocol !== "http:" && protocol !== "https:") {
      return false;
    }

    return /\.[a-z]{2,}$/i.test(hostname);
  } catch {
    return false;
  }
}
