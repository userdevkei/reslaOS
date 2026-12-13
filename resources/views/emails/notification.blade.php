@php
    $system = setting('branding.system_name', config('app.name'));
    $accent = setting('branding.primary_color', '#0f4c81');
    $tone   = ['danger' => '#b91c1c', 'warning' => '#b45309', 'success' => '#15803d'][$level] ?? $accent;
@endphp
<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f3f4f6;font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#111827">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    <tr><td align="center">
        <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb">
            <tr><td style="height:4px;background:{{ $tone }}"></td></tr>
            <tr><td style="padding:24px 28px">
                <div style="font-size:12px;color:#6b7280;text-transform:uppercase;letter-spacing:.06em">{{ $system }}</div>
                <h1 style="font-size:18px;margin:8px 0 12px">{{ $heading }}</h1>
                @if ($recipientName)<p style="margin:0 0 10px">Hello {{ $recipientName }},</p>@endif
                @if ($body)<p style="margin:0 0 18px;line-height:1.55;white-space:pre-line">{{ $body }}</p>@endif
                @if ($url)
                    <a href="{{ $url }}" style="display:inline-block;background:{{ $accent }};color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:7px;font-weight:600">Open in {{ $system }}</a>
                @endif
            </td></tr>
            <tr><td style="padding:14px 28px;background:#f9fafb;font-size:12px;color:#6b7280">Automatic message — you receive it because of your role in {{ $system }}.</td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
