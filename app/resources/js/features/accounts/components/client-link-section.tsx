import { Link } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupButton,
  InputGroupInput,
} from "@zilfu/ui/input-group";
import { BanIcon, CheckIcon, CopyIcon, RefreshCwIcon, SendIcon } from "lucide-react";
import { DateTime } from "luxon";
import { useState } from "react";
import { cn } from "@/shared/lib/utils";
import { copyLink } from "../use-cases/use-connect-links";

export interface ConnectLinksState {
  /** Whether the space owner's plan includes client links. */
  available: boolean;
  /** Whether the viewer owns the space, and so the plan an upgrade would change. */
  can_upgrade: boolean;
  /** The live general link, if one is out. */
  active: { id: number; url: string; expires_at: string } | null;
}

function expiresIn(iso: string): string {
  const hours = Math.max(1, Math.round(DateTime.fromISO(iso).diffNow().as("hours")));

  return `${hours}h`;
}

/**
 * Where an agency hands account connection to its client: a link the client
 * opens without a Zilfu login, signing in on each platform themselves.
 */
export function ClientLinkSection({
  state,
  pending,
  onCreate,
  onRevoke,
  className,
}: {
  state: ConnectLinksState;
  pending: boolean;
  onCreate: () => void;
  onRevoke: (id: number) => void;
  className?: string;
}) {
  const { available, active, can_upgrade } = state;

  return (
    <div className={cn("flex gap-3", className)}>
      <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
        <SendIcon className="size-4" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col gap-3">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="min-w-0 flex-1">
            <p className="text-sm font-medium">Don't have the login? Ask your client.</p>
            <p className="mt-0.5 text-sm text-pretty text-muted-foreground">
              {available
                ? "Send them a link. They sign in on each platform themselves and the accounts appear here. No passwords shared."
                : can_upgrade
                  ? "Send clients a link to connect their own accounts, no passwords shared. Available on paid plans."
                  : "Send clients a link to connect their own accounts, no passwords shared. Ask the workspace owner to upgrade to a paid plan."}
            </p>
          </div>
          {available && !active && (
            <Button
              size="sm"
              className="shrink-0 self-start sm:self-center"
              disabled={pending}
              onClick={onCreate}
            >
              Create client link
            </Button>
          )}
          {!available && can_upgrade && (
            <Button
              asChild
              size="sm"
              variant="outline"
              className="shrink-0 self-start sm:self-center"
            >
              <Link href="/settings/subscription">Upgrade</Link>
            </Button>
          )}
        </div>

        {available && active && (
          <ActiveLink link={active} pending={pending} onReplace={onCreate} onRevoke={onRevoke} />
        )}
      </div>
    </div>
  );
}

/**
 * A link in a read-only field with Copy inside it. `children` adds more
 * buttons after Copy, inside the same field.
 */
function LinkField({
  url,
  label,
  children,
}: {
  url: string;
  label: string;
  children?: React.ReactNode;
}) {
  const [copied, setCopied] = useState(false);

  const copy = async () => {
    if (await copyLink(url)) {
      setCopied(true);
      setTimeout(() => {
        return setCopied(false);
      }, 2000);
    }
  };

  return (
    <InputGroup className="h-9 min-w-0">
      <InputGroupInput
        readOnly
        value={url}
        aria-label={label}
        onFocus={(e) => {
          return e.currentTarget.select();
        }}
        className="truncate font-mono text-xs text-muted-foreground"
      />
      <InputGroupAddon align="inline-end" className="gap-0.5">
        <InputGroupButton variant="secondary" size="xs" onClick={copy}>
          {copied ? <CheckIcon /> : <CopyIcon />}
          {copied ? "Copied" : "Copy"}
        </InputGroupButton>
        {children}
      </InputGroupAddon>
    </InputGroup>
  );
}

function ActiveLink({
  link,
  pending,
  onReplace,
  onRevoke,
}: {
  link: NonNullable<ConnectLinksState["active"]>;
  pending: boolean;
  onReplace: () => void;
  onRevoke: (id: number) => void;
}) {
  return (
    <div className="flex flex-col gap-2">
      <LinkField url={link.url} label="Client link">
        <span aria-hidden className="mx-1 h-4 w-px bg-border" />
        <InputGroupButton
          size="icon-xs"
          disabled={pending}
          onClick={onReplace}
          title="Replace link (the current one stops working)"
          aria-label="Replace link"
        >
          <RefreshCwIcon />
        </InputGroupButton>
        <InputGroupButton
          size="icon-xs"
          disabled={pending}
          onClick={() => {
            return onRevoke(link.id);
          }}
          title="Revoke link"
          aria-label="Revoke link"
          className="hover:bg-destructive/10 hover:text-destructive"
        >
          <BanIcon />
        </InputGroupButton>
      </LinkField>
      <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
        <span className="size-1.5 shrink-0 rounded-full bg-emerald-500" />
        Active, expires in {expiresIn(link.expires_at)}. Share it only with your client.
      </p>
    </div>
  );
}
