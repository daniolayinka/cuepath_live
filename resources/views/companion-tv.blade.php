<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pair TV · CuePath</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#101e3c;color:white;font:clamp(18px,2.5vw,36px) system-ui;text-align:center}main{padding:1em}strong{display:block;font:700 2.6em monospace;letter-spacing:.12em}a{color:white}</style></head>
<body><main><h1>Pair this TV</h1><p>In CuePath Remote, open Present on TV and enter this code.</p><strong>{{ $code }}</strong><p id="status" role="status">Code valid for five minutes.</p><a href="{{ route('companion.tv') }}">Get a new code</a></main>
<script>
const expires = Date.now() + 300000;
async function poll() {
    try {
        const response = await fetch(@js(route('companion.tv.status')), { headers: { 'X-CuePath-Display': @js($secret) }, cache: 'no-store' });
        if (!response.ok) throw Error();
        const result = await response.json();
        if (result.projector) { location.replace(result.projector); return; }
        document.querySelector('#status').textContent = 'Waiting for Remote…';
    } catch { document.querySelector('#status').textContent = 'Reconnecting…'; }
    if (Date.now() < expires) setTimeout(poll, 3500);
    else document.querySelector('#status').textContent = 'Code expired. Get a new code to pair.';
}
poll();
</script></body></html>
