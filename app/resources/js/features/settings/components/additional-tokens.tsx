import { router, useForm, usePage } from "@inertiajs/react";
import { Alert, AlertAction, AlertDescription, AlertTitle } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from "@zilfu/ui/collapsible";
import { Field, FieldError, FieldGroup, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Separator } from "@zilfu/ui/separator";
import { CheckCircle2Icon, ChevronRightIcon } from "lucide-react";
import { useState } from "react";
import { useClipboard } from "@/shared/hooks/use-clipboard";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import { formatDateTime } from "@/shared/lib/dates";
import { cn } from "@/shared/lib/utils";
import type { Token } from "../types";

/**
 * Folded away, because a second token is for a machine you want to revoke on
 * its own — a CI job, a shared box, a `zilfu login` on a laptop — and most
 * accounts never need one. The key above covers the API, MCP and the CLI.
 */
export function AdditionalTokens({ tokens }: { tokens: Token[] }) {
  const { flash } = usePage().props;
  const { copied, copy } = useClipboard();
  const { confirm } = useConfirmation();
  const tokenForm = useForm({ name: "" });

  const [showTokens, setShowTokens] = useState(() => {
    return Boolean(flash.new_token);
  });

  const onCreateToken = useFormSubmission(() => {
    tokenForm.post("/api-tokens", {
      onSuccess: () => {
        return tokenForm.reset("name");
      },
    });
  });

  const onDeleteToken = async (token: Token) => {
    if (
      await confirm({
        message: "Delete this token?",
        description: "Any agent or API client using this token stops working immediately.",
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      router.delete(`/api-tokens/${token.id}`);
    }
  };

  return (
    <Collapsible open={showTokens} onOpenChange={setShowTokens}>
      <CollapsibleTrigger className="flex w-full items-center gap-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground">
        <ChevronRightIcon
          className={cn("size-4 transition-transform", showTokens && "rotate-90")}
        />
        Additional tokens
        {tokens.length > 0 && <span className="text-xs">({tokens.length})</span>}
      </CollapsibleTrigger>
      <CollapsibleContent className="flex flex-col gap-6 pt-4">
        <Card>
          <CardHeader>
            <CardTitle>Create a token</CardTitle>
            <CardDescription>
              A separate token for one machine or script, revocable on its own. Shown once — it
              cannot be revealed again the way your API key can.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <form onSubmit={onCreateToken}>
              <FieldGroup>
                <Field>
                  <FieldLabel htmlFor="token-name">Token Name</FieldLabel>
                  <Input
                    id="token-name"
                    type="text"
                    placeholder="e.g. My App"
                    value={tokenForm.data.name}
                    onChange={(event) => {
                      return tokenForm.setData("name", event.target.value);
                    }}
                  />
                  {tokenForm.errors.name && <FieldError>{tokenForm.errors.name}</FieldError>}
                </Field>
                <Button type="submit" disabled={tokenForm.processing}>
                  Create Token
                </Button>
              </FieldGroup>
            </form>
          </CardContent>
        </Card>

        {flash.new_token && (
          <Alert variant="default">
            <CheckCircle2Icon />
            <AlertTitle>Your new API token. Copy it now as it won't be shown again.</AlertTitle>
            <AlertDescription>{flash.new_token}</AlertDescription>
            <AlertAction>
              <Button
                type="button"
                variant="outline"
                size="xs"
                onClick={() => {
                  return copy(flash.new_token!);
                }}
              >
                {copied ? "Copied!" : "Copy"}
              </Button>
            </AlertAction>
          </Alert>
        )}

        {tokens.length > 0 && (
          <Card>
            <CardHeader>
              <CardTitle>Existing Tokens</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="flex flex-col">
                {tokens.map((token, index) => {
                  return (
                    <div key={token.id}>
                      {index > 0 && <Separator className="my-3" />}
                      <div className="flex items-center justify-between">
                        <div className="flex flex-col gap-0.5">
                          <span className="text-sm font-medium">{token.name}</span>
                          <span className="text-xs text-muted-foreground">
                            Created {formatDateTime(token.created_at)}
                            {token.last_used_at &&
                              ` · Last used ${formatDateTime(token.last_used_at)}`}
                          </span>
                        </div>
                        <Button
                          type="button"
                          size="sm"
                          onClick={() => {
                            return onDeleteToken(token);
                          }}
                        >
                          Delete
                        </Button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </CardContent>
          </Card>
        )}
      </CollapsibleContent>
    </Collapsible>
  );
}
