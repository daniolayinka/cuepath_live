<?php

return [
    'embed_hosts' => [
        'www.youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com',
        'public.flourish.studio', 'flo.uri.sh', 'datawrapper.dwcdn.net',
        'docs.google.com', 'www.google.com', 'open.spotify.com', 'w.soundcloud.com',
        ...array_filter(array_map('trim', explode(',', env('CONTENT_EMBED_HOSTS', '')))),
    ],
];
