<x-mail::message>
# Your subscription has been cancelled

We weren't able to collect payment for your {{ $plan ? '**'.$plan->label().'** ' : '' }}subscription after several attempts, so it has been cancelled.

Here's what that means for your workspace:

- Your connected accounts are paused, and scheduled posts won't publish.
- Anyone you invited to your workspace no longer has access.
- Nothing has been deleted — your accounts, posts and analytics are all kept.

To pick up where you left off, choose a plan and your accounts will be switched back on. Any posts that couldn't go out while your plan was inactive will need to be scheduled again.

<x-mail::button :url="$url">
Choose a plan
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
