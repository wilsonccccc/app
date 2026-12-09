<x-mail::message>
# You've been invited to {{ $organization->name }}

**{{ $inviter->name ?? $inviter->email }}** has invited you to join **{{ $organization->name }}** on **{{ config('app.name') }}**.

@if ($spaceCount > 1)
Accepting gives you access to all {{ $spaceCount }} of their workspaces.
@else
Click the button below to accept the invitation and join the team.
@endif

<x-mail::button :url="$acceptUrl">
Accept Invitation
</x-mail::button>

This invitation expires on **{{ $expiresAt->format('M d, Y \a\t H:i T') }}**.

If you weren't expecting this invitation, you can safely ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
