import { useForm } from "@inertiajs/react";
import { hasReachedLimit } from "@/shared/lib/quota";

interface UseImportAccountsArgs {
  token: string;
  pages: { sid: string }[];
  unavailableSids: string[];
  existingSids: string[];
  remainingQuota: number | null;
  /**
   * Start with the space's existing pages ticked. Right for a member, whose
   * reconnect has to restore them; wrong for a client, who should share only
   * what they tick themselves.
   */
  preselectExisting?: boolean;
}

/** Select importable platform pages (quota-gated) and submit them for import. */
export function useImportAccounts({
  token,
  pages,
  unavailableSids,
  existingSids,
  remainingQuota,
  preselectExisting = true,
}: UseImportAccountsArgs) {
  // Preselect every page this space already holds a row for — including
  // soft-disconnected ones, which are exactly what a reconnect flow is here
  // to restore. Seeding from the active-only list left the disconnected page
  // unchecked, so reconnects silently skipped it and the badge never cleared.
  const { data, setData, post, processing } = useForm<{ selected_sids: string[] }>({
    selected_sids: (preselectExisting ? existingSids : []).filter((sid) => {
      return (
        pages.some((p) => {
          return p.sid === sid;
        }) && !unavailableSids.includes(sid)
      );
    }),
  });

  const consumesQuota = (sid: string) => {
    return !existingSids.includes(sid);
  };

  const newSelectedCount = data.selected_sids.filter(consumesQuota).length;
  const atQuotaCap = hasReachedLimit(newSelectedCount, remainingQuota);

  const toggle = (sid: string) => {
    if (unavailableSids.includes(sid)) {
      return;
    }

    const isSelected = data.selected_sids.includes(sid);

    if (!isSelected && atQuotaCap && consumesQuota(sid)) {
      return;
    }

    setData(
      "selected_sids",
      isSelected
        ? data.selected_sids.filter((s) => {
            return s !== sid;
          })
        : [...data.selected_sids, sid],
    );
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    post(`/oauth/import/${token}`);
  };

  return {
    selectedSids: data.selected_sids,
    atQuotaCap,
    consumesQuota,
    toggle,
    submit,
    processing,
  };
}
