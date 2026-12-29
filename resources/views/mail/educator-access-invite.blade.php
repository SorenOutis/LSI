<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your LSI Educator Invite</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e4e4e7;">
                    <tr>
                        <td style="padding:28px 32px 16px 32px;">
                            <p style="margin:0 0 8px 0;font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#d97757;">
                                LSI Educator Access Approved
                            </p>
                            <h1 style="margin:0;font-size:22px;line-height:1.3;font-weight:700;color:#09090b;">
                                Welcome, {{ $accessRequest->name }}!
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 32px 24px 32px;font-size:15px;line-height:1.6;color:#3f3f46;">
                            <p style="margin:0 0 14px 0;">
                                Your request to create an educator workspace on LSI has been approved for
                                <strong style="color:#09090b;">{{ $accessRequest->workspace_name }}</strong>.
                            </p>
                            <p style="margin:0 0 20px 0;">
                                Use the verified link below to set your password, create your first section, and start your 14-day free trial. This link is bound to
                                <strong style="color:#09090b;">{{ $accessRequest->email }}</strong> and can only be used once.
                            </p>

                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 0 20px 0;">
                                <tr>
                                    <td style="border-radius:9999px;background-color:#09090b;">
                                        <a href="{{ $inviteUrl }}" style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;">
                                            Set Up Your Workspace &rarr;
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 10px 0;font-size:13px;color:#71717a;">
                                This link expires on <strong style="color:#3f3f46;">{{ $expiresAtLabel }} PHT</strong>.
                            </p>
                            <p style="margin:0;font-size:12px;color:#a1a1aa;word-break:break-all;">
                                If the button doesn't work, paste this URL into your browser:<br>
                                {{ $inviteUrl }}
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
