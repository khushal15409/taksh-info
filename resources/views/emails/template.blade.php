{{-- The Taksh design around every email template. The same file is in all four apps.
     $subject, $body (HTML), $buttonText, $buttonUrl, and $logoPath when sending or $logoSrc in the preview. --}}
@php $logo = isset($message) && ! empty($logoPath) ? $message->embed($logoPath) : ($logoSrc ?? null); @endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f1ec;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f1ec;">
    <tr><td align="center" style="padding:28px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">
            <tr><td style="height:5px;line-height:5px;font-size:0;background:#f26a1b;">&nbsp;</td></tr>
            <tr><td style="padding:26px 28px 0;">
                @if ($logo)
                    <img src="{{ $logo }}" alt="Taksh" height="40" style="display:block;height:40px;width:auto;border:0;">
                @else
                    <span style="font-size:24px;font-weight:800;color:#f26a1b;">Taksh</span>
                @endif
            </td></tr>
            <tr><td style="padding:22px 28px 0;">
                <h1 style="margin:0;font-size:22px;line-height:1.3;font-weight:700;color:#1c2430;">{{ $subject }}</h1>
            </td></tr>
            <tr><td style="padding:14px 28px 4px;font-size:15px;line-height:1.65;color:#465063;word-break:break-word;">{!! $body !!}</td></tr>
            @if ($buttonText && $buttonUrl)
                <tr><td style="padding:6px 28px 8px;">
                    <a href="{{ $buttonUrl }}" style="display:inline-block;background:#f26a1b;color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:13px 26px;border-radius:10px;">{{ $buttonText }}</a>
                </td></tr>
            @endif
            <tr><td style="padding:22px 28px 26px;">
                <div style="border-top:1px solid #eceff4;padding-top:16px;font-size:12px;line-height:1.6;color:#6b7686;">
                    You got this email because you use Taksh.<br>&copy; {{ now()->year }} Taksh
                </div>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
