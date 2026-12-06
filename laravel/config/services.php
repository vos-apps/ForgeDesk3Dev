<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tiger_bridge' => [
        // The small Node service (separate repo, not part of this app) that
        // owns the TigerStop's serial port and the Zebra printer's socket —
        // runs on the shop tablet itself.
        'url' => env('TIGER_BRIDGE_URL', 'http://127.0.0.1:9111'),

        // Shared secret the bridge requires on every request (see
        // tiger-bridge/.env.example's BRIDGE_TOKEN) so only ForgeDesk can
        // move the saw or trigger the printer — not just anyone on the LAN.
        'token' => env('TIGER_BRIDGE_TOKEN'),

        // No tiger-bridge reachable from here (e.g. local dev away from the
        // shop). When true, App\Services\CutFlow\TigerBridgeClient simulates
        // every response instead of making an HTTP call.
        'fake' => env('TIGER_BRIDGE_FAKE', false),

        // Where the bridge's source lives, for the admin "Download bridge" button on the
        // CutFlow settings page. The image bakes a copy at /opt/tiger-bridge (dev compose
        // bind-mounts the repo's tiger-bridge/ there); on a bare checkout it is ../tiger-bridge.
        'source_dir' => env('TIGER_BRIDGE_SOURCE_DIR'),

        // Fake mode only: simulated TigerStop travel limits in inches, so the
        // out-of-range handling can be exercised without a bridge. Null = none.
        'fake_limit_min' => env('TIGER_BRIDGE_FAKE_LIMIT_MIN') !== null ? (float) env('TIGER_BRIDGE_FAKE_LIMIT_MIN') : null,
        'fake_limit_max' => env('TIGER_BRIDGE_FAKE_LIMIT_MAX') !== null ? (float) env('TIGER_BRIDGE_FAKE_LIMIT_MAX') : null,
    ],

    // Office label printer: CUPS on a Raspberry Pi, printed to over IPP. (The shop's Zebra is set up
    // entirely in Admin > System Settings; 'sizes' and 'fake' below apply to both.)
    // The print server IP and label size are set in Admin > System Settings; the IP replaces the
    // host in 'url' below, which still supplies the queue path (and the address when none is saved).
    // Use the IP: mDNS names like kprint.local don't resolve inside the Docker container.
    'label_printer' => [
        'url' => env('LABEL_PRINTER_URL', 'http://192.168.4.31:631/printers/label'),
        'default_size' => '4x3',
        // Label stock, width x height: PDF page size in points and the IPP media name sent to CUPS.
        'sizes' => [
            '4x3' => ['points' => [288, 216], 'media' => env('LABEL_PRINTER_MEDIA_4X3', 'custom_4x3_4x3in')],
            '4x6' => ['points' => [288, 432], 'media' => env('LABEL_PRINTER_MEDIA_4X6', 'na_index-4x6_4x6in')],
        ],
        // No printer reachable (e.g. dev away from the shop): log instead of sending.
        'fake' => env('LABEL_PRINTER_FAKE', false),
        // Rasterize PDFs to PWG raster here (Ghostscript) instead of sending the PDF. Tried 2026-11-21: NOT faster on the shop CUPS box (84s vs 59s), so off.
        'rasterize' => env('LABEL_PRINTER_RASTERIZE', false),
        'dpi' => env('LABEL_PRINTER_DPI', 203),
    ],

];
