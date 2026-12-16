<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <title>CuePath Connect compositor</title>
    @php
        // Production media must not navigate or restart when the development server hot-reloads.
        $compositorVite = clone app(\Illuminate\Foundation\Vite::class);
        $compositorVite->useHotFile(storage_path('framework/connect-compositor.hot'));
    @endphp
    {!! $compositorVite('resources/js/app.js') !!}
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
