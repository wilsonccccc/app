import { Button } from "@zilfu/ui/button";
import { CheckIcon, CopyIcon } from "lucide-react";
import { useState } from "react";

/**
 * A row of code with its own copy button, so the tick lands on the button that
 * was actually pressed rather than every button on the card at once.
 *
 * `onCopy` is for the rows that carry the key: they cannot copy what is on
 * screen, because what is on screen is masked.
 */
export function CopyBlock({
  label,
  value,
  onCopy,
}: {
  label: string;
  value: string;
  onCopy?: () => Promise<boolean>;
}) {
  const [copied, setCopied] = useState(false);

  const copy = async () => {
    const ok = onCopy
      ? await onCopy()
      : await navigator.clipboard.writeText(value).then(
          () => {
            return true;
          },
          () => {
            return false;
          },
        );

    if (ok) {
      setCopied(true);
      setTimeout(() => {
        return setCopied(false);
      }, 2000);
    }
  };

  return (
    <div className="flex items-start gap-2">
      <pre className="min-w-0 flex-1 overflow-x-auto rounded-lg border border-input bg-muted/40 px-3 py-2.5 font-mono text-xs leading-relaxed">
        <code>{value}</code>
      </pre>
      <Button
        type="button"
        variant="outline"
        size="icon"
        aria-label={copied ? `${label} copied` : `Copy ${label}`}
        onClick={copy}
      >
        {copied ? <CheckIcon /> : <CopyIcon />}
      </Button>
    </div>
  );
}
