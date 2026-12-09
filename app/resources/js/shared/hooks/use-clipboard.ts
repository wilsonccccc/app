import { useState } from "react";

export function useClipboard(resetMs = 2000) {
  const [copied, setCopied] = useState(false);

  function copy(text: string) {
    navigator.clipboard.writeText(text);
    setCopied(true);
    setTimeout(() => {
      return setCopied(false);
    }, resetMs);
  }

  return { copied, copy };
}
