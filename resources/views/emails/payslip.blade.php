<!DOCTYPE html>
<html lang="en"><body style="margin:0;padding:24px;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#111827">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:10px">
    <tr><td style="padding:24px 28px;font-size:15px;line-height:1.55">
        Dear {{ $employeeName }},<br><br>
        Your payslip for <strong>{{ $periodLabel }}</strong> is attached.<br>
        The PDF is password-protected: the password is your <strong>KRA PIN in capital letters</strong>.<br><br>
        Questions about your pay? Reply to HR — do not forward this email.
    </td></tr>
    <tr><td style="padding:14px 28px;border-top:1px solid #e5e7eb;font-size:13px;color:#6b7280">
        {{ setting('organization.trading_name') ?: config('app.name') }} · Confidential
    </td></tr>
</table>
</body></html>
