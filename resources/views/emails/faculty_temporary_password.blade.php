<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SKEDYUL Faculty Account</title>
</head>

<body style="margin:0; padding:0; background-color:#f1f5f9; color:#172033; font-family:Arial, Helvetica, sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
        style="background-color:#f1f5f9; padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"
                    style="width:100%; max-width:600px; background-color:#ffffff; border-radius:14px; overflow:hidden;">
                    <tr>
                        <td align="center"
                            style="padding:22px 24px; background-color:#102b58; color:#ffffff; font-size:24px; font-weight:700; letter-spacing:1px;">
                            SKED<span style="color:#55a6ff;">YUL</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:34px 36px 20px;">
                            @if ($isPreview)
                                <p
                                    style="margin:0 0 8px; color:#2563eb; font-size:12px; font-weight:700; letter-spacing:1px; text-transform:uppercase;">
                                    Email preview</p>
                                <h1 style="margin:0 0 18px; color:#102b58; font-size:25px; line-height:1.3;">SKEDYUL
                                    account email preview</h1>
                                <p style="margin:0 0 18px; color:#475569; font-size:15px; line-height:1.6;">Hello
                                    {{ $name }}, this preview shows the message a faculty member will receive.
                                    No account was created, and the sample password cannot be used to sign in.</p>
                            @else
                                <p
                                    style="margin:0 0 8px; color:#2563eb; font-size:12px; font-weight:700; letter-spacing:1px; text-transform:uppercase;">
                                    Faculty account invitation</p>
                                <h1 style="margin:0 0 18px; color:#102b58; font-size:25px; line-height:1.3;">Your
                                    SKEDYUL account is ready</h1>
                                <p style="margin:0 0 14px; color:#334155; font-size:15px; line-height:1.6;">Hello
                                    <strong>{{ $name }}</strong>,</p>
                                <p style="margin:0 0 22px; color:#475569; font-size:15px; line-height:1.6;">A system
                                    administrator has created your faculty account. Use the sign-in details below to
                                    access SKEDYUL and complete your faculty profile.</p>
                            @endif

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
                                style="margin:0 0 22px; background-color:#f8fafc; border:1px solid #dbe5f1; border-radius:10px;">
                                <tr>
                                    <td
                                        style="padding:16px 18px 6px; color:#64748b; font-size:12px; font-weight:700; letter-spacing:.5px; text-transform:uppercase;">
                                        Sign-in email</td>
                                </tr>
                                <tr>
                                    <td
                                        style="padding:0 18px 16px; color:#102b58; font-size:15px; font-weight:700; word-break:break-word;">
                                        {{ $email }}</td>
                                </tr>
                                <tr>
                                    <td
                                        style="padding:14px 18px 6px; border-top:1px solid #dbe5f1; color:#64748b; font-size:12px; font-weight:700; letter-spacing:.5px; text-transform:uppercase;">
                                        Temporary password</td>
                                </tr>
                                <tr>
                                    <td
                                        style="padding:0 18px 17px; color:#102b58; font-family:Consolas, 'Courier New', monospace; font-size:16px; font-weight:700; word-break:break-all;">
                                        {{ $temporaryPassword }}</td>
                                </tr>
                            </table>

                            <table role="presentation" cellspacing="0" cellpadding="0" border="0"
                                style="margin:0 auto 24px;">
                                <tr>
                                    <td align="center" style="border-radius:8px; background-color:#2563eb;">
                                        <a href="{{ $loginUrl }}"
                                            style="display:inline-block; padding:13px 24px; color:#ffffff; font-size:15px; font-weight:700; text-decoration:none;">Sign
                                            in to SKEDYUL</a>
                                    </td>
                                </tr>
                            </table>

                            @if ($isPreview)
                                <p style="margin:0 0 18px; color:#64748b; font-size:13px; line-height:1.6;">This preview
                                    was sent to check SKEDYUL email delivery.</p>
                            @else
                                <h2 style="margin:0 0 10px; color:#102b58; font-size:17px;">Next steps</h2>
                                <ol
                                    style="margin:0 0 18px; padding-left:21px; color:#475569; font-size:14px; line-height:1.8;">
                                    <li>Sign in using the email and temporary password above.</li>
                                    <li>Complete your educational background when SKEDYUL prompts you.</li>
                                    <li>After saving your profile, continue to your faculty dashboard.</li>
                                </ol>
                                <p style="margin:0 0 12px; color:#475569; font-size:13px; line-height:1.6;">For your
                                    security, change your temporary password in your account settings after completing
                                    your profile. Do not share your password.</p>
                                <p style="margin:0 0 18px; color:#475569; font-size:13px; line-height:1.6;">If you were
                                    not expecting this account, contact your department administrator.</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td
                            style="padding:18px 36px 24px; border-top:1px solid #e2e8f0; color:#64748b; font-size:12px; line-height:1.6;">
                            Regards,<br>
                            <strong style="color:#102b58;">{{ config('app.name') }}</strong> — Faculty Scheduling System
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
