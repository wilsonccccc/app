<x-mail::message>
# Inactive users pruned

**Warned ({{ count($warned) }}):** {{ $warned === [] ? 'none' : implode(', ', $warned) }}

**Deleted ({{ count($deleted) }}):** {{ $deleted === [] ? 'none' : implode(', ', $deleted) }}

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
