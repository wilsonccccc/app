<x-mail::message>
# Your account will be deleted on {{ $deletionDate }}

Hi {{ $name }},

You haven't used your {{ config('app.name') }} account in over {{ $inactiveDays }} days and have nothing scheduled, so we'll delete it on **{{ $deletionDate }}**.

That removes your workspace for good, including your connected accounts, posts, media and link-in-bio page.

Want to keep it? Just sign in before then and nothing will be deleted.

<x-mail::button :url="$url">
Sign in
</x-mail::button>

If you no longer need the account, you don't have to do anything.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
