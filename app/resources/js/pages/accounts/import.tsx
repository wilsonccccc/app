import { Link, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Checkbox } from "@zilfu/ui/checkbox";
import { CheckIcon, SparklesIcon } from "lucide-react";
import { AccountAvatar } from "@/components/account-avatar";
import { OAuthFlash, useImportAccounts } from "@/features/accounts";
import { AppLayout } from "@/layouts/app-layout";
import { settingsPanelSectionUrl } from "@/shared/lib/settings-panel-url";
import { useSocials } from "@/shared/platforms/use-socials";

/**
 * Where cancelling lands. A fixed address rather than the current URL, because
 * this page is a detour inside the connect flow — its own URL is a one-shot
 * import token, and reopening the panel over that would be reopening the
 * detour.
 */
const SETTINGS_ACCOUNTS_URL = settingsPanelSectionUrl("/posts", "accounts");

interface ImportablePage {
  sid: string;
  name: string;
  picture: string | null;
  missing_scopes?: string[];
}

interface Props {
  social: string;
  token: string;
  pages: ImportablePage[];
  already_imported_sids: string[];
  unavailable_sids: string[];
  existing_sids: string[];
  remaining_quota: number | null;
}

function AccountsImport({
  social,
  token,
  pages,
  already_imported_sids,
  unavailable_sids,
  existing_sids,
  remaining_quota,
}: Props) {
  const { flash } = usePage().props;
  const { socials } = useSocials();

  const meta = socials.find((s) => {
    return s.id === social;
  });

  const { selectedSids, atQuotaCap, consumesQuota, toggle, submit, processing } = useImportAccounts(
    {
      token,
      pages,
      unavailableSids: unavailable_sids,
      existingSids: existing_sids,
      remainingQuota: remaining_quota,
    },
  );

  return (
    // The product tour holds still here: this is the middle of connecting.
    <form
      onSubmit={submit}
      className="mx-auto flex max-w-xl flex-col gap-6 pt-4 pb-12 md:pt-12"
      data-tour-hold
    >
      <div>
        <h1 className="text-lg font-semibold">Import {meta?.name ?? social} accounts</h1>
        <p className="text-sm text-muted-foreground">Choose which accounts to add to this space.</p>
      </div>

      {flash.oauth_error && <OAuthFlash message={flash.oauth_error} variant="error" />}

      {atQuotaCap && (
        <div className="flex items-start gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 text-sm">
          <SparklesIcon className="mt-0.5 size-4 shrink-0 text-primary" />
          <div className="flex-1">
            <p className="font-medium">
              {remaining_quota === 0
                ? "Your plan is at its account limit."
                : `Your plan has ${remaining_quota} account ${remaining_quota === 1 ? "slot" : "slots"} left.`}
            </p>
            <p className="mt-0.5 text-muted-foreground">
              Upgrade your plan to import more accounts.
            </p>
          </div>
          <Button asChild size="sm">
            <Link href="/settings/subscription">Upgrade plan</Link>
          </Button>
        </div>
      )}

      {pages.length === 0 ? (
        <div className="rounded-xl border border-input p-6 text-center text-sm text-muted-foreground">
          No accounts available to import.
        </div>
      ) : (
        <ul className="flex flex-col gap-2">
          {pages.map((page) => {
            const alreadyImported = already_imported_sids.includes(page.sid);
            const needsReconnect = !alreadyImported && existing_sids.includes(page.sid);
            const unavailable = unavailable_sids.includes(page.sid);
            const selected = selectedSids.includes(page.sid);
            const quotaBlocked = !selected && atQuotaCap && consumesQuota(page.sid);

            return (
              <li key={page.sid}>
                <label
                  className={`flex items-center gap-3 rounded-xl border px-4 py-3 transition-colors ${
                    unavailable || quotaBlocked
                      ? "cursor-not-allowed border-input opacity-60"
                      : selected
                        ? "cursor-pointer border-primary/40 bg-primary/5"
                        : "cursor-pointer border-input hover:border-foreground/30 hover:bg-muted/50"
                  }`}
                >
                  <Checkbox
                    checked={selected}
                    disabled={unavailable || quotaBlocked}
                    onCheckedChange={() => {
                      return toggle(page.sid);
                    }}
                    aria-label={`Import ${page.name}`}
                  />
                  <AccountAvatar social={social} src={page.picture} name={page.name} />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium">{page.name}</p>
                    {page.missing_scopes && page.missing_scopes.length > 0 && (
                      <p className="mt-0.5 text-[11px] text-amber-600 dark:text-amber-500">
                        Not granted: {page.missing_scopes.join(", ")}
                      </p>
                    )}
                  </div>
                  {unavailable ? (
                    <span className="ml-auto inline-flex shrink-0 items-center gap-1 text-[11px] text-muted-foreground">
                      Connected to another space
                    </span>
                  ) : needsReconnect ? (
                    <span className="ml-auto inline-flex shrink-0 items-center gap-1 text-[11px] text-amber-600 dark:text-amber-500">
                      Needs reconnect
                    </span>
                  ) : (
                    alreadyImported && (
                      <span className="ml-auto inline-flex shrink-0 items-center gap-1 text-[11px] text-muted-foreground">
                        <CheckIcon className="size-3" /> Already imported
                      </span>
                    )
                  )}
                </label>
              </li>
            );
          })}
        </ul>
      )}

      <div className="flex items-center justify-end gap-2">
        <Button asChild variant="ghost" type="button">
          <a href={SETTINGS_ACCOUNTS_URL}>Cancel</a>
        </Button>
        <Button type="submit" disabled={processing || selectedSids.length === 0}>
          Import selected
        </Button>
      </div>
    </form>
  );
}

AccountsImport.layout = (page: React.ReactNode) => {
  return <AppLayout title="Import accounts">{page}</AppLayout>;
};

export default AccountsImport;
