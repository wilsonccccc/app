import { router } from "@inertiajs/react";
import { DateRangePicker as DateRangeControl } from "@zilfu/ui/date-range-picker";
import { ANALYTICS_RELOAD_PROPS, carriedSort } from "../domain/format";
import { todayIn } from "../domain/range";

interface Props {
  from: string;
  to: string;
  accountId: number | null;
  /** The space's zone — the one the report already resolved its window in. */
  timezone: string;
}

/**
 * The account is unchanged, so the reader's ordering still means something and
 * comes along; the page number does not, because the new window rarely has the
 * page they were on. See `carriedSort`.
 */
function applyRange(from: string, to: string, accountId: number | null) {
  const params: Record<string, string> = {
    from,
    to,
    ...carriedSort(window.location.search),
  };

  if (accountId !== null) {
    params.account_id = String(accountId);
  }

  router.get("/analytics", params, {
    preserveState: true,
    preserveScroll: true,
    only: ANALYTICS_RELOAD_PROPS,
  });
}

export function DateRangePicker({ from, to, accountId, timezone }: Props) {
  return (
    <DateRangeControl
      from={from}
      to={to}
      timezone={timezone}
      maxDate={todayIn(timezone)}
      size="sm"
      align="end"
      onChange={(range) => {
        return applyRange(range.from, range.to, accountId);
      }}
    />
  );
}
