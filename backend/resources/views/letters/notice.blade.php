<!doctype html>
{{--
    A notice by mail: what it is about, one sentence, and one way in. A mailbox is read on a lock screen and forwarded, so nothing
    of what lies behind the door stands here, and the way leads to the door and to no page behind it. It is laid out in tables with
    its styles on each piece, because that is what every reader of mail understands; it has no picture, asks for no file and is
    whole without its colours. The same sentence goes beside it as plain text.
--}}
@php
    $arabic = $locale === 'ar';
    $house = $arabic ? 'لوحة بريمير' : 'Premier Dashboard';
    $letters = "font-family:Alexandria,Geist,-apple-system,'Segoe UI',Tahoma,Arial,sans-serif;";
    // Some notices say in their sentence what their name said already.
    $adds = rtrim($body, '.') !== rtrim($title, '.');
    $start = $arabic ? 'right' : 'left';
@endphp
<html lang="{{ $locale }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $title }}</title>
    <style>
        @media (prefers-color-scheme: dark) {
            .page { background: #000000 !important; }
            .said { background: #1a1b1e !important; }
            .said h1 { color: #ffffff !important; }
            .said p, .why { color: #c6c8cf !important; }
        }
        @media (max-width: 520px) { .said, .house, .why { padding-left: 24px !important; padding-right: 24px !important; } .said h1 { font-size: 26px !important; } }
    </style>
</head>
<body class="page" style="margin:0;padding:0;background:#e8eaee;">
<table role="presentation" class="page" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#e8eaee;">
    <tr><td align="center" style="padding:24px 8px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">
            <tr><td class="house" align="{{ $start }}" style="padding:20px 40px;border-radius:26px;background:#0a0a0c;color:#ffffff;{{ $letters }}font-size:17px;font-weight:600;line-height:1.4;">{{ $house }}</td></tr>
            <tr><td height="8" style="height:8px;font-size:0;line-height:0;">&nbsp;</td></tr>
            <tr><td class="said" align="{{ $start }}" style="padding:40px;border-radius:26px;background:#ffffff;">
                <h1 style="margin:0;color:#0a0a0c;{{ $letters }}font-size:30px;font-weight:700;line-height:1.35;">{{ $title }}</h1>
                @if ($adds)<p style="margin:12px 0 0;color:#43454f;{{ $letters }}font-size:17px;line-height:1.65;">{{ $body }}</p>@endif
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:32px;"><tr>
                    <td bgcolor="#d2fb28" style="border-radius:999px;background:#d2fb28;"><a href="{{ $address }}" style="display:inline-block;padding:14px 32px;color:#0d1000;{{ $letters }}font-size:15px;font-weight:600;line-height:24px;text-decoration:none;">{{ $arabic ? 'افتح لوحة بريمير' : 'Open Premier Dashboard' }}</a></td>
                </tr></table>
            </td></tr>
            <tr><td class="why" align="{{ $start }}" style="padding:16px 40px 0;color:#43454f;{{ $letters }}font-size:12px;line-height:1.65;">{{ $arabic ? 'التفاصيل داخل اللوحة وحدها.' : 'The details are in the dashboard alone.' }}</td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
