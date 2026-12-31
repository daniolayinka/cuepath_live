<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $channel === null ? 'YouTube connection cancelled' : 'YouTube channel connected' }} · CuePath</title>
    <style>
        body { margin: 0; min-height: 100svh; display: grid; place-items: center; background: #f1f2f9; color: #10204d; font: 1rem/1.5 system-ui, sans-serif; }
        main { box-sizing: border-box; width: min(32rem, 100%); padding: 2rem; background: white; border-radius: 1rem; }
        .brand { display: flex; align-items: center; gap: .6rem; }
        main { overflow-wrap: anywhere; }
        h1 { font-size: 1.6rem; line-height: 1.2; }
        a { display: inline-block; padding: .6rem 1rem; background: #10204d; color: white; border-radius: .4rem; }
        a:focus-visible { outline: 3px solid #10204d; outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <div class="brand"><img src="/brand/cuepath-color.svg" width="40" height="40" alt=""><strong>CuePath Studio</strong></div>
        @if ($channel === null)
        <h1>YouTube connection cancelled</h1>
        <p>Your channel settings are unchanged. You can connect to YouTube later from Studio.</p>
        @else
            <h1>YouTube channel connected</h1>
            <p><strong>{{ $channel }}</strong> is connected to CuePath.</p>
            <p>Return to Studio and open <strong>Stream</strong> when you’re ready to set up your broadcast.</p>
        @endif
        <a href="{{ route('studio') }}">Back to Studio</a>
    </main>
</body>
</html>
