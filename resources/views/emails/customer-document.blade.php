@php $org = setting('organization.trading_name') ?: config('app.name'); @endphp
<!DOCTYPE html>
<html lang="en"><body style="margin:0;padding:24px;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#111827">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:10px">
    <tr><td style="padding:22px 28px 8px;font-size:18px;font-weight:bold">{{ $org }}</td></tr>
    <tr><td style="padding:8px 28px 22px;font-size:15px;line-height:1.6">
        {{ $greeting }}<br><br>
        @foreach ($lines as $l){!! nl2br(e($l)) !!}<br>@endforeach
        <br>Reply to this email if anything is not as expected.
    </td></tr>
    <tr><td style="padding:14px 28px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280">
        {{ $org }}{{ setting('organization.phone') ? ' · ' . setting('organization.phone') : '' }}{{ setting('organization.email') ? ' · ' . setting('organization.email') : '' }}
    </td></tr>
</table>
</body></html>
