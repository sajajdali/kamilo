<?php

/*
| Incoming-call popup in the admin panel.
| The call center (Neuron) POSTs call events to
|   /api/external-api/voip/v1/call-events   (Authorization: Bearer <voip token>)
| and every open admin page shows a live popup for each inbound call.
*/
return [
    // Set to false to hide the popup everywhere.
    'enabled' => env('INCOMING_CALLS_ENABLED', true),

    // Realtime push. Without a key the popup falls back to polling every few seconds.
    'pusher' => [
        'app_id' => env('PUSHER_APP_ID'),
        'key' => env('PUSHER_APP_KEY'),
        'secret' => env('PUSHER_APP_SECRET'),
        'cluster' => env('PUSHER_APP_CLUSTER', 'mt1'),
        // Only for a self-hosted Pusher-compatible server (soketi, laravel-websockets).
        'host' => env('PUSHER_HOST'),
        'port' => env('PUSHER_PORT'),
        'scheme' => env('PUSHER_SCHEME', 'https'),
    ],

    'channel' => 'private-incoming-calls',
    'event' => 'call.updated',

    // Polling interval (seconds) used when Pusher is not configured or not connected.
    'poll_seconds' => 4,

    // A call that never sent call.ended disappears after this many minutes.
    'stale_minutes' => 120,
];
