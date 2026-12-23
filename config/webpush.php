<?php

return [
    'enabled' => (bool) env('WEBPUSH_ENABLED', false),
    'public_key' => env('WEBPUSH_PUBLIC_KEY'),
    'private_key' => env('WEBPUSH_PRIVATE_KEY'),
    'subject' => env('WEBPUSH_SUBJECT', 'mailto:circuteca@gmail.com'),
    'endpoint_hosts' => ['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'web.push.apple.com'],
];
