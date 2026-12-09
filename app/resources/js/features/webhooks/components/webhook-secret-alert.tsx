import { Alert, AlertAction, AlertDescription, AlertTitle } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import { CheckCircle2Icon } from "lucide-react";
import { useClipboard } from "@/shared/hooks/use-clipboard";

/** One-time reveal of a freshly created webhook's signing secret. */
export function WebhookSecretAlert({ secret }: { secret: string }) {
  const { copied, copy } = useClipboard();

  return (
    <Alert variant="default">
      <CheckCircle2Icon />
      <AlertTitle>Your webhook signing secret. Copy it now — it won't be shown again.</AlertTitle>
      <AlertDescription>{secret}</AlertDescription>
      <AlertAction>
        <Button
          type="button"
          variant="outline"
          size="xs"
          onClick={() => {
            return copy(secret);
          }}
        >
          {copied ? "Copied!" : "Copy"}
        </Button>
      </AlertAction>
    </Alert>
  );
}
