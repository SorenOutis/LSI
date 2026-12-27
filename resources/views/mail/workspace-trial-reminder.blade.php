<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Workspace Trial Update</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f5f5f4; color: #1c1917; padding: 32px 16px;">
    <div style="max-width: 520px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e5e4; border-radius: 20px; padding: 32px;">
        <p style="font-size: 11px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #d97757; margin: 0 0 8px;">
            {{ $stage === 'expired' ? 'Trial Ended' : 'Trial Reminder' }}
        </p>
        <h1 style="font-size: 22px; font-weight: 700; margin: 0 0 12px; color: #0c0a09;">
            @if ($stage === 'expired')
                {{ $workspaceName }} is now paused
            @else
                {{ $daysRemaining }} {{ \Illuminate\Support\Str::plural('day', $daysRemaining) }} left in your free trial
            @endif
        </h1>
        <p style="font-size: 14px; line-height: 1.6; color: #57534e; margin: 0 0 20px;">
            @if ($stage === 'expired')
                Your free trial ended on <strong>{{ $trialEndsAtLabel }}</strong> (PHT). All courses, exams, sections, and student grades are safely preserved. Activate a seat plan anytime to resume full access immediately.
            @else
                Your free trial for <strong>{{ $workspaceName }}</strong> ends on <strong>{{ $trialEndsAtLabel }}</strong> (PHT). Activate your workspace seat plan before then to avoid any interruption for your classes.
            @endif
        </p>
        <a
            href="{{ $adminUrl }}"
            style="display: inline-block; background-color: #0c0a09; color: #ffffff; text-decoration: none; font-size: 13px; font-weight: 600; padding: 12px 24px; border-radius: 999px;"
        >
            {{ $stage === 'expired' ? 'Activate Workspace Plan' : 'Review Workspace Plan' }}
        </a>
        <p style="font-size: 12px; color: #a8a29e; margin: 24px 0 0;">
            Active exams are never interrupted by a trial lock. If locked, your workspace data is preserved for 30 days so you can export your gradebook CSV or reactivate anytime.
        </p>
    </div>
</body>
</html>
