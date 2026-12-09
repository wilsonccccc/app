/**
 * The props that have to come back whenever a conversation changes status.
 *
 * `counts` drives the tabs; `inbox_unanswered` is the shared prop behind the
 * sidebar's Inbox badge. They move together — every reply, ignore and reopen
 * changes both — and the badge is on screen throughout a triage session, so
 * refreshing one without the other leaves a stale number in plain sight.
 */
export const COUNT_PROPS = ["counts", "inbox_unanswered"] as const;
