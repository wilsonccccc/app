import { Button } from "@zilfu/ui/button";
import { Check, Copy } from "lucide-react";
import { useState } from "react";

/** Copies a docs page as Markdown, ready to paste into an AI assistant. */
export function CopyMarkdownButton({ href }: { href: string }) {
  const [copied, setCopied] = useState(false);

  async function copy() {
    // Handed over as a promise because Safari drops clipboard access after an await.
    const text = fetch(href).then(async (response) => {
      if (!response.ok) {
        throw new Error(`Could not load ${href}`);
      }

      return new Blob([await response.text()], { type: "text/plain" });
    });

    try {
      await navigator.clipboard.write([new ClipboardItem({ "text/plain": text })]);
      setCopied(true);
      setTimeout(() => {
        setCopied(false);
      }, 1800);
    } catch {
      // Clipboard blocked or the page failed to load: don't claim success.
    }
  }

  const Icon = copied ? Check : Copy;

  return (
    <Button type="button" variant="outline" size="sm" onClick={copy}>
      <Icon aria-hidden />
      <span aria-live="polite">{copied ? "Copied" : "Copy as Markdown"}</span>
    </Button>
  );
}
