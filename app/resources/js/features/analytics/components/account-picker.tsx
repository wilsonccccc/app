import { router } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@zilfu/ui/command";
import { Popover, PopoverContent, PopoverTrigger } from "@zilfu/ui/popover";
import { ChevronsUpDownIcon } from "lucide-react";
import { useState } from "react";
import { AccountAvatar } from "@/components/account-avatar";
import type { Account } from "@/shared/types";
import { ANALYTICS_RELOAD_PROPS } from "../domain/format";

/**
 * One account at a time.
 *
 * The multi-select this replaces produced a page whose every figure was pooled
 * across platforms, which is a number with no meaning — a Threads view and a
 * Facebook reach do not add up. Selecting is now the same act as choosing what
 * the metrics mean.
 */
export function AccountPicker({
  accounts,
  accountId,
  from,
  to,
}: {
  accounts: Account[];
  accountId: number | null;
  from?: string;
  to?: string;
}) {
  const [open, setOpen] = useState(false);

  const selectedAccount = accounts.find((account) => {
    return account.id === accountId;
  });

  /**
   * Neither the table's sort nor its page comes along. A sort key is a metric
   * key out of ONE platform's catalogue, so carrying `saves` from Instagram to
   * a Facebook page is a 422, and the new account's range is a different length
   * anyway.
   */
  const select = (next: string) => {
    const params: Record<string, string> = { account_id: next };

    if (from && to) {
      params.from = from;
      params.to = to;
    }

    router.get("/analytics", params, {
      preserveState: true,
      preserveScroll: true,
      only: ANALYTICS_RELOAD_PROPS,
    });
  };

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          variant="outline"
          size="sm"
          role="combobox"
          aria-label="Account"
          aria-expanded={open}
          className="w-56 justify-between font-normal"
        >
          {selectedAccount ? (
            <span className="flex min-w-0 items-center gap-2">
              <AccountAvatar
                social={selectedAccount.social}
                src={selectedAccount.avatar}
                name={selectedAccount.display_name}
                size="xs"
              />
              <span className="truncate">{selectedAccount.display_name}</span>
            </span>
          ) : (
            <span className="truncate text-muted-foreground">Select an account</span>
          )}
          <ChevronsUpDownIcon data-icon="inline-end" className="opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) p-0" align="start">
        <Command>
          <CommandInput placeholder="Search accounts..." />
          <CommandList className="max-h-64">
            <CommandEmpty>No accounts found.</CommandEmpty>
            <CommandGroup>
              {accounts.map((account) => {
                return (
                  <CommandItem
                    key={account.id}
                    value={`${account.display_name} ${account.handler} ${account.social} ${account.id}`}
                    data-checked={account.id === accountId}
                    onSelect={() => {
                      select(String(account.id));
                      setOpen(false);
                    }}
                  >
                    {/* The network rides on the avatar rather than trailing the name:
                      one mark for "this account, on this network", the same one the
                      sidebar and the composer use. */}
                    <AccountAvatar
                      social={account.social}
                      src={account.avatar}
                      name={account.display_name}
                      size="xs"
                    />
                    <span className="truncate">{account.display_name}</span>
                  </CommandItem>
                );
              })}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
