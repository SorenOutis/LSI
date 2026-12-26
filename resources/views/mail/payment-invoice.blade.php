<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment Receipt {{ $invoiceNumber }}</title>
</head>
<body style="margin: 0; padding: 32px 16px; background-color: #f4f4f5; font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Text', 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #18181b;">
    <div style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e4e4e7; border-radius: 24px; overflow: hidden;">
        {{-- Header --}}
        <div style="padding: 28px 32px 20px; border-bottom: 1px solid #f4f4f5;">
            <table width="100%" cellpadding="0" cellspacing="0" role="presentation">
                <tr>
                    <td style="vertical-align: middle;">
                        <p style="margin: 0; font-size: 12px; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; color: #71717a;">
                            {{ $schoolName }}
                        </p>
                        <h1 style="margin: 6px 0 0; font-size: 20px; font-weight: 700; letter-spacing: -0.02em; color: #09090b;">
                            Payment Receipt
                        </h1>
                        <p style="margin: 4px 0 0; font-size: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; color: #71717a;">
                            {{ $invoiceNumber }}
                        </p>
                    </td>
                    <td align="right" style="vertical-align: top;">
                        <span style="display: inline-block; padding: 5px 12px; border-radius: 999px; background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; font-size: 11px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase;">
                            Paid
                        </span>
                    </td>
                </tr>
            </table>
        </div>

        {{-- Hero Amount --}}
        <div style="padding: 28px 32px; text-align: center; background-color: #fafafa; border-bottom: 1px solid #f4f4f5;">
            <p style="margin: 0; font-size: 12px; font-weight: 500; color: #71717a;">
                Amount Paid
            </p>
            <p style="margin: 6px 0 8px; font-size: 36px; font-weight: 700; letter-spacing: -0.03em; color: #09090b;">
                {{ $amountLabel }}
            </p>
            <p style="margin: 0; font-size: 13px; color: #52525b;">
                Thank you! Your payment has been confirmed and your access is active.
            </p>
        </div>

        {{-- Details Table --}}
        <div style="padding: 24px 32px;">
            <table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="border: 1px solid #e4e4e7; border-radius: 16px; border-collapse: separate; border-spacing: 0; overflow: hidden; font-size: 13px;">
                <tr>
                    <td style="padding: 12px 16px; color: #71717a; border-bottom: 1px solid #f4f4f5;">Item / Plan</td>
                    <td align="right" style="padding: 12px 16px; font-weight: 600; color: #09090b; border-bottom: 1px solid #f4f4f5;">{{ $itemLabel }}</td>
                </tr>
                <tr>
                    <td style="padding: 12px 16px; color: #71717a; border-bottom: 1px solid #f4f4f5;">Customer</td>
                    <td align="right" style="padding: 12px 16px; font-weight: 500; color: #09090b; border-bottom: 1px solid #f4f4f5;">{{ $customerLabel }}</td>
                </tr>
                <tr>
                    <td style="padding: 12px 16px; color: #71717a; border-bottom: 1px solid #f4f4f5;">Payment Method</td>
                    <td align="right" style="padding: 12px 16px; font-weight: 500; color: #09090b; border-bottom: 1px solid #f4f4f5;">{{ $transaction->provider }}</td>
                </tr>
                <tr>
                    <td style="padding: 12px 16px; color: #71717a; border-bottom: 1px solid #f4f4f5;">Reference</td>
                    <td align="right" style="padding: 12px 16px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 12px; color: #09090b; border-bottom: 1px solid #f4f4f5;">{{ $transaction->reference }}</td>
                </tr>
                <tr>
                    <td style="padding: 12px 16px; color: #71717a; border-bottom: 1px solid #f4f4f5;">Date &amp; Time</td>
                    <td align="right" style="padding: 12px 16px; font-weight: 500; color: #09090b; border-bottom: 1px solid #f4f4f5;">{{ $paidAtLabel }}</td>
                </tr>
                <tr>
                    <td style="padding: 12px 16px; color: #71717a;">Status</td>
                    <td align="right" style="padding: 12px 16px; font-weight: 600; color: #047857;">Paid</td>
                </tr>
            </table>

            <div style="margin-top: 24px; text-align: center;">
                <a href="{{ $ctaUrl }}"
                   style="display: inline-block; padding: 12px 28px; border-radius: 999px; background-color: #18181b; color: #ffffff; font-size: 13px; font-weight: 600; text-decoration: none;">
                    {{ $ctaLabel }}
                </a>
            </div>

            <p style="margin: 24px 0 0; font-size: 11px; line-height: 1.6; color: #71717a; text-align: center;">
                This is an automated receipt from {{ $schoolName }}. Keep this email for your records.
                If you have questions about this payment, reply with invoice number {{ $invoiceNumber }}.
            </p>
        </div>
    </div>
</body>
</html>
