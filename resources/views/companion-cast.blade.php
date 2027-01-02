<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>CuePath TV</title>
<style>body{background:#101e3c;color:white;font:32px system-ui;text-align:center}iframe{position:fixed;inset:0;width:100%;height:100%;border:0}</style>
<script src="https://www.gstatic.com/cast/sdk/libs/caf_receiver/v3/cast_receiver_framework.js"></script></head>
<body><p>Waiting for CuePath Remote…</p><iframe hidden title="Live projector output" allow="autoplay; fullscreen"></iframe>
<script>
const receiver = cast.framework.CastReceiverContext.getInstance();
receiver.addCustomMessageListener('urn:x-cast:com.cuepath.projector', event => {
    const path = event.data?.path;
    if (typeof path !== 'string' || !/^\/(?:projector\/[a-zA-Z0-9]{64}|[a-z0-9][a-z0-9-]*-[a-z2-9]{6})$/.test(path)) return;
    const frame = document.querySelector('iframe');
    frame.src = path + '?display=1';
    frame.hidden = false;
});
receiver.start({disableIdleTimeout: true});
</script></body></html>
