<?php

return [
    // Base URL of the self-hosted Reacher backend (Docker container).
    'base_url' => rtrim((string) env('REACHER_BASE_URL', 'http://127.0.0.1:8080'), '/'),

    // Shared secret sent as x-reacher-secret (RCH__HEADER_SECRET in Reacher).
    'secret' => env('REACHER_SECRET'),

    // HTTP timeout for a single verification request, in seconds.
    'timeout' => (int) env('REACHER_TIMEOUT', 25),
    'connect_timeout' => (int) env('REACHER_CONNECT_TIMEOUT', 5),

    // Minimum spacing between verification requests across all workers (ms).
    // Gentle on upstream MX servers and reduces "too many connections" replies.
    'min_interval_ms' => (int) env('REACHER_MIN_INTERVAL_MS', 1000),

    // Max emails accepted per pasted verification batch.
    'max_emails_per_batch' => (int) env('REACHER_MAX_EMAILS_PER_BATCH', 5000),

    // Queue name and worker hints (run two Supervisor processes, each with --memory=128).
    'queue' => env('REACHER_QUEUE', 'default'),
    'workers' => (int) env('REACHER_WORKERS', 2),

    // Retry/backoff for temporary SMTP/network errors.
    'tries' => (int) env('REACHER_TRIES', 3),
    'backoff_seconds' => array_map('intval', explode(',', (string) env('REACHER_BACKOFF', '10,60,300'))),
];
