export type AccountAlertTone = "error" | "warning";

export interface AccountAlert {
  tone: AccountAlertTone;
  /** The whole message, in one line: the only room the accounts panel has. */
  summary: string;
}

/** The distinct accounts behind a set of "accountId:capability" entries. */
function accountsInItems(items: string[]): string[] {
  return [
    ...new Set(
      items.map((item) => {
        return item.split(":")[0];
      }),
    ),
  ];
}

/**
 * One signal for the space's connections, derived from both failure modes.
 *
 * A dead connection outranks a degraded one: it stops publishing outright, and
 * reconnecting it fixes the missing permission on the way past. Every surface
 * reading from this one branch is what stops them contradicting each other — a
 * summary reading "an account needs attention" above a red dot about a revoked
 * token is worse than either alone.
 */
export function accountAlertFor(alerts: {
  disconnected: string[];
  degraded: string[];
}): AccountAlert | undefined {
  const { disconnected, degraded } = alerts;

  if (disconnected.length > 0) {
    const count = disconnected.length;
    const noun = count === 1 ? "account" : "accounts";

    return {
      tone: "error",
      summary: `${count} ${noun} ${count === 1 ? "needs" : "need"} to be reconnected`,
    };
  }

  if (degraded.length > 0) {
    // One account can lose several capabilities at once, and the reader cares
    // how many accounts are hurt, not how many switches went off.
    const count = accountsInItems(degraded).length;
    const noun = count === 1 ? "account" : "accounts";

    return {
      tone: "warning",
      summary: `${count} ${noun} ${count === 1 ? "is" : "are"} missing a permission`,
    };
  }

  return undefined;
}

/**
 * The capabilities one account has lost, off the same `degraded` list the
 * summary above counts.
 *
 * The roster in the Settings panel reads this from AccountResource, which
 * resolves it properly. The sidebar has no such resource — it carries a lean
 * identity roster on purpose — so it reads the gaps back out of the alerts
 * every response already computes, rather than paying for a second scan of
 * every account's scopes just to put a colour on a row.
 */
export function degradedCapabilitiesFor(
  alerts: { degraded: string[] },
  accountId: number,
): string[] {
  const prefix = `${accountId}:`;

  return alerts.degraded
    .filter((item) => {
      return item.startsWith(prefix);
    })
    .map((item) => {
      return item.slice(prefix.length);
    });
}
