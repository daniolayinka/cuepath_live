<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;padding:24px;background:#f3f4fa;color:#171d35;font-family:Arial,sans-serif;line-height:1.8">
<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $preheader }}</div>
<table role="presentation" style="width:100%;max-width:640px;margin:auto;border-collapse:collapse"><tr><td style="padding:24px;background:#171d35;color:#ffffff;font-size:25px;font-weight:bold">CuePath</td></tr><tr><td style="background:#ffffff;padding:32px">
@if($isPreview)<p style="padding:10px;background:#eef0fb;font-size:12px">{{ $testMessage ? 'Test email · not included in campaign reports' : 'Email preview · tracking disabled' }}</p>@endif
<h1 style="font-size:28px;line-height:1.3">{{ $subjectLine }}</h1>
<div style="font-size:16px;overflow-wrap:anywhere">{!! $bodyHtml !!}</div>
</td></tr><tr><td style="padding:24px;text-align:center;color:#626b83;font-size:12px">From cue to screen.
@if($preferencesUrl)<p><a href="{{ $preferencesUrl }}" style="color:#626b83">Email preferences / unsubscribe</a></p>@else<p>An email-preferences link is included in each customer email.</p>@endif
</td></tr></table>
@if($openUrl)<img src="{{ $openUrl }}" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0">@endif
</body></html>
