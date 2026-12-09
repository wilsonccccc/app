<x-mail::message>
# New User Signup

@if ($invitedToOrganization)
A new user signed up **from an invitation** on **{{ config('app.name') }}**.
@else
A new user has signed up on **{{ config('app.name') }}**.
@endif

**Name:** {{ $user->name }}

**Email:** {{ $user->email }}

**Method:** {{ ucfirst($method) }}

@if ($invitedToOrganization)
**Invited to:** {{ $invitedToOrganization }}@if ($invitedBy) by {{ $invitedBy }}@endif

@endif
**Date:** {{ $user->created_at->format('M d, Y \a\t H:i T') }}

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
