<x-mail::message>
@if ($isPreview)
# SKEDYUL Temporary Password Email Preview
@else
# Your SKEDYUL faculty account is ready
@endif

Hello **{{ $name }}**,

@if ($isPreview)
This is a preview of the faculty account email. **No account was created**, and the sample password below cannot be used to sign in.
@else
An administrator added your faculty account to **SKEDYUL**.
@endif

<x-mail::panel>
Email: **{{ $email }}**

Temporary password: **{{ $temporaryPassword }}**
</x-mail::panel>

<x-mail::button :url="$loginUrl">
Sign in to SKEDYUL
</x-mail::button>

@if ($isPreview)
This preview was sent to verify SKEDYUL's configured email delivery.
@else
After signing in, change your temporary password in your account settings. If you were not expecting this account, contact your department administrator.
@endif

Regards,<br>
**{{ config('app.name') }}** — Faculty Scheduling System
</x-mail::message>
