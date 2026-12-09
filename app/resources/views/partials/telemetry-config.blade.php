<script>
    window.__ZILFU_TELEMETRY__ = {{ Illuminate\Support\Js::from([
        'privacyUrl' => rtrim(config('app.marketing_url'), '/').'/privacy',
        {{-- Client connect pages set clientPage (ConnectLinkController::protect): their URL is a credential. --}}
        'disabled' => session()->has('impersonate_admin_id') || ($clientPage ?? false),
        'clientPage' => $clientPage ?? false,
        'user' => ! session()->has('impersonate_admin_id') && auth()->check()
            ? ['id' => (string) auth()->id(), 'email' => auth()->user()->email, 'name' => auth()->user()->name]
            : null,
        'posthogKey' => config('telemetry.posthog.key'),
        'posthogHost' => config('telemetry.posthog.host'),
        'sentryDsn' => config('telemetry.sentry_dsn'),
        'crispWebsiteId' => config('telemetry.crisp_website_id'),
        'cookieDomain' => config('telemetry.cookie_domain'),
    ]) }};
</script>
