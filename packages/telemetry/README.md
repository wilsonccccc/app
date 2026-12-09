# @zilfu/telemetry

Shared browser consent, PostHog, and React consent UI for the Laravel app and landing.
Each application creates one controller with explicit public configuration. Construction is safe
during SSR; `ConsentManager` starts the controller after mounting. Both consent surfaces use `@zilfu/ui` components and inherit the host theme.
Include `packages/telemetry/src` in each app's Tailwind sources.

```tsx
import { createTelemetry } from "@zilfu/telemetry";
import { ConsentManager } from "@zilfu/telemetry/react";

const telemetry = createTelemetry({
  surface: "landing",
  cookieDomain: "zilfu.app",
  posthog: {
    key: "public-project-token",
    apiHost: "https://eu.i.posthog.com",
    uiHost: "https://eu.posthog.com",
  },
});

// Render once at the application root.
<ConsentManager telemetry={telemetry} privacyUrl="/privacy" />;
```

## Ownership

- The controller owns consent persistence, vendor loading, withdrawal, and settings state.
- Router adapters call `pageview(window.location.href)` on initial render and navigation.
  Automatic PostHog pageviews, including those emitted by consent transitions, are filtered;
  repeated consecutive URLs are deduplicated. Page-leave tracking remains enabled.
- Laravel supplies identity with `identify(user)` or `identify(null)` and disables tracking
  while impersonating. Landing leaves identity unspecified, preserving consented cross-host identity.
- Product events use `capture(name, properties)`; PostHog receives a `surface` property on events.

## Consent contract and migration

`consent.json` is read by TypeScript and `App\Support\CookieConsent`. Keep it in the PHP runtime
image as well as the browser builds. Bump its version when a category or covered vendor is added.
Version 3 choices remain valid; the retired `marketing` field in older cookies is ignored.

On `zilfu.app` hosts, consent uses a parent-domain cookie. Existing host-only choices migrate with
their original timestamp and expiry. Choices expire one year after they were saved, including on
the server. The latest valid choice wins across duplicate cookies; a conflicting tie
uses rejection. Malformed or stale duplicates require a new choice. The configured domain is ignored
on unrelated preview hosts and localhost. Cookies do not share consent across different root domains.

The controller rechecks cookies on focus, page visibility, browser history restoration, and tracking
calls. Withdrawal clears current-host and configured-domain vendor cookies and local analytics
storage.

PostHog retains Zilfu's cookieless `on_reject` behavior before analytics permission and after rejection.
Identified, persistent analytics requires analytics consent.
The PostHog project's cookieless server hash setting must remain enabled.

## Deployment

Both apps use the same PostHog project.

- The app reads `POSTHOG_KEY`, `POSTHOG_HOST` and `TELEMETRY_COOKIE_DOMAIN` at runtime
  (`app/config/telemetry.php`). Without a key, analytics and the consent banner stay off.
- The landing site builds in `VITE_POSTHOG_KEY`, `VITE_POSTHOG_HOST` (the PostHog API host or a
  reverse proxy, defaulting to `https://eu.i.posthog.com`) and `VITE_TELEMETRY_COOKIE_DOMAIN`
  (defaulting to `zilfu.app`).

Landing image publishing reads the GitHub repository variables `VITE_POSTHOG_KEY` and optionally
`VITE_POSTHOG_HOST` and `VITE_TELEMETRY_COOKIE_DOMAIN`.

Run `pnpm --filter @zilfu/telemetry test` and `pnpm --filter @zilfu/telemetry typecheck` for package checks.
