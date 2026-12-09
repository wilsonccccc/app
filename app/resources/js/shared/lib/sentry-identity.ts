import * as Sentry from "@sentry/react";

/**
 * Attach the signed-in account id to error events.
 *
 * Sentry gets the id and nothing else — no email, no name. That is all triage
 * needs: it turns "0 users affected" into a real blast radius, tells one
 * unlucky session apart from a systemic break, and we can resolve the id to an
 * account ourselves whenever someone has to be contacted. Sending the email
 * would only duplicate what the id already resolves to, in a place we would
 * then have to guard.
 *
 * Deliberately outside the cookie-consent gate: this keeps the service working
 * rather than measuring the people using it, which is the same footing Sentry
 * itself boots on in app.tsx. `send_default_pii` stays off, so nothing else
 * about the account rides along.
 */

type AuthProps = { auth?: { user?: { id: number | string } | null } };

let lastUserId: string | null = null;

export function syncSentryIdentity(props: Record<string, unknown>): void {
  const { auth } = props as AuthProps;

  // Responses that share no auth prop say nothing about who is signed in, so
  // they must not read as a sign-out — leave the last known identity in place.
  if (auth === undefined) {
    return;
  }

  const id = auth.user ? String(auth.user.id) : null;

  if (id === lastUserId) {
    return;
  }

  lastUserId = id;
  Sentry.setUser(id === null ? null : { id });
}
