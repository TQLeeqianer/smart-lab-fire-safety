<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set a new SafeLab password</title>
</head>
<body style="margin:0;padding:0;background:#f4f6fa;color:#1a1b1f;font-family:Arial,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f6fa;padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border:1px solid #e3e6ee;border-radius:12px;overflow:hidden;">
                <tr>
                    <td style="padding:30px 34px 18px;">
                        <div style="display:inline-block;padding:10px 13px;border-radius:10px;background:#edf3ff;color:#0058bc;font-size:20px;font-weight:700;">S</div>
                        <h1 style="margin:22px 0 8px;font-size:26px;line-height:34px;">Set a new password</h1>
                        <p style="margin:0;color:#5f6675;font-size:15px;line-height:23px;">Hello {{ $recipientName }}, someone asked to set a new password for your SafeLab account.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 34px 30px;">
                        <p style="margin:0 0 22px;color:#5f6675;font-size:14px;line-height:22px;">Use the button below to choose a new password. Your old password keeps working until you do.</p>
                        <a href="{{ $resetUrl }}" style="display:inline-block;padding:14px 22px;border-radius:9px;background:#0058bc;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;">Set new password</a>
                        <p style="margin:24px 0 8px;color:#5f6675;font-size:12px;line-height:19px;">This one-time link works for {{ $minutes }} minutes and only once.</p>
                        <p style="margin:0;color:#7a8190;font-size:11px;line-height:18px;word-break:break-all;">If the button does not open, use this link:<br><a href="{{ $resetUrl }}" style="color:#0058bc;">{{ $resetUrl }}</a></p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:18px 34px;border-top:1px solid #eceef3;color:#7a8190;font-size:11px;line-height:17px;">If you did not ask for this, you can ignore this email: your password stays the same. Tell your SafeLab administrator if it keeps happening.</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
