<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Educator Access Request</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e4e4e7;">
                    <tr>
                        <td style="padding:28px 32px 16px 32px;">
                            <p style="margin:0 0 8px 0;font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#d97757;">
                                LSI Admin Alert
                            </p>
                            <h1 style="margin:0;font-size:21px;line-height:1.3;font-weight:700;color:#09090b;">
                                New educator access request
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 32px 24px 32px;font-size:14px;line-height:1.6;color:#3f3f46;">
                            <p style="margin:0 0 16px 0;">
                                An educator requested access to create a school workspace on LSI:
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px 0;border:1px solid #e4e4e7;border-radius:12px;background-color:#fafafa;">
                                <tr>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e4e4e7;color:#71717a;width:36%;">Name</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e4e4e7;font-weight:600;color:#09090b;">{{ $accessRequest->name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e4e4e7;color:#71717a;">Email</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e4e4e7;font-weight:600;color:#09090b;">{{ $accessRequest->email }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e4e4e7;color:#71717a;">School / Workspace</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e4e4e7;font-weight:600;color:#09090b;">{{ $accessRequest->workspace_name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;{{ $accessRequest->notes ? 'border-bottom:1px solid #e4e4e7;' : '' }}color:#71717a;">Level</td>
                                    <td style="padding:10px 14px;{{ $accessRequest->notes ? 'border-bottom:1px solid #e4e4e7;' : '' }}font-weight:600;color:#09090b;">{{ $schoolLevelLabel }}</td>
                                </tr>
                                @if ($accessRequest->notes)
                                    <tr>
                                        <td style="padding:10px 14px;color:#71717a;vertical-align:top;">Notes</td>
                                        <td style="padding:10px 14px;color:#3f3f46;">{{ $accessRequest->notes }}</td>
                                    </tr>
                                @endif
                            </table>

                            <table role="presentation" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="border-radius:9999px;background-color:#09090b;">
                                        <a href="{{ $reviewUrl }}" style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;">
                                            Review &amp; Approve in LSI Admin &rarr;
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
