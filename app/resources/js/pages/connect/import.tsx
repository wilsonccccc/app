import { Button } from "@zilfu/ui/button";
import { Checkbox } from "@zilfu/ui/checkbox";
import { CheckIcon } from "lucide-react";
import { AccountAvatar } from "@/components/account-avatar";
import { ConnectShell } from "@/components/connect-shell";
import { OAuthFlash, useImportAccounts } from "@/features/accounts";
import { PLATFORMS } from "@/shared/platforms/registry";
import type { FlashMessage } from "@/shared/types";

interface Props {
  social: string;
  token: string;
  organization_name: string | null;
  pages: { sid: string; name: string; picture: string | null; missing_scopes?: string[] }[];
  already_imported_sids: string[];
  unavailable_sids: string[];
  existing_sids: string[];
  connect_error?: FlashMessage | null;
}

/**
 * The page picker for a client on a connect link: their login returned
 * several Pages or organizations, and they choose which to share. The import
 * token in the URL is what authorizes it, not a session.
 */
export default function ConnectImport({
  social,
  token,
  organization_name,
  pages,
  already_imported_sids,
  unavailable_sids,
  existing_sids,
  connect_error,
}: Props) {
  const platform = PLATFORMS.find((p) => {
    return p.id === social;
  });

  const { selectedSids, toggle, submit, processing } = useImportAccounts({
    token,
    pages,
    unavailableSids: unavailable_sids,
    existingSids: existing_sids,
    // The agency's plan room is not shown to a client; the server refuses
    // a selection that does not fit.
    remainingQuota: null,
    preselectExisting: false,
  });

  const who = organization_name ?? "Your agency";

  return (
    <ConnectShell title={`Choose ${platform?.name ?? social} accounts`}>
      <header className="flex flex-col gap-1.5">
        <h1 className="text-xl font-semibold tracking-tight text-balance sm:text-2xl">
          Which {platform?.name ?? social} accounts should {who} manage?
        </h1>
        <p className="text-sm leading-relaxed text-pretty text-muted-foreground">
          Your login gave access to more than one. Tick the ones to share, then press the button at
          the bottom. Anything you leave unticked stays private.
        </p>
      </header>

      <form onSubmit={submit} className="mt-6 flex flex-col gap-5">
        {connect_error && <OAuthFlash message={connect_error} variant="error" />}

        <ul className="flex flex-col gap-2">
          {pages.map((page) => {
            const alreadyImported = already_imported_sids.includes(page.sid);
            const unavailable = unavailable_sids.includes(page.sid);
            const selected = selectedSids.includes(page.sid);
            const blocked = unavailable;

            return (
              <li key={page.sid}>
                <label
                  className={`flex items-center gap-3 rounded-xl border px-4 py-3 transition-colors ${
                    blocked
                      ? "cursor-not-allowed border-input opacity-60"
                      : selected
                        ? "cursor-pointer border-primary/40 bg-primary/5"
                        : "cursor-pointer border-input hover:border-foreground/30 hover:bg-muted/50"
                  }`}
                >
                  <Checkbox
                    checked={selected}
                    disabled={blocked}
                    onCheckedChange={() => {
                      return toggle(page.sid);
                    }}
                    aria-label={`Share ${page.name}`}
                  />
                  <AccountAvatar social={social} src={page.picture} name={page.name} />
                  <span className="min-w-0 flex-1 truncate text-sm font-medium">{page.name}</span>
                  {unavailable ? (
                    <span className="shrink-0 text-[11px] text-muted-foreground">
                      Connected elsewhere
                    </span>
                  ) : (
                    alreadyImported && (
                      <span className="inline-flex shrink-0 items-center gap-1 text-[11px] text-muted-foreground">
                        <CheckIcon className="size-3" /> Already shared
                      </span>
                    )
                  )}
                </label>
              </li>
            );
          })}
        </ul>

        <Button type="submit" size="lg" disabled={processing || selectedSids.length === 0}>
          {selectedSids.length > 1
            ? `Share ${selectedSids.length} accounts`
            : "Share selected account"}
        </Button>
      </form>
    </ConnectShell>
  );
}
