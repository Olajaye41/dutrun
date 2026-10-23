<?php

return [
    'api_token_ttl_hours' => (int) env('DUTRUN_API_TOKEN_TTL_HOURS', 12),

    'client_tracking_ttl_days' => (int) env('DUTRUN_CLIENT_TRACKING_TTL_DAYS', 90),

    'client_portal_url' => env('DUTRUN_CLIENT_PORTAL_URL', 'https://dutrun.com.ng'),

    'whatsapp_number' => env('DUTRUN_WHATSAPP_NUMBER', '2347074290975'),

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('DUTRUN_ALLOWED_ORIGINS', 'http://127.0.0.1:5173,http://127.0.0.1:5174,https://admin.dutrun.com.ng,https://dutrun.com.ng'))
    ))),

    'backup_path' => env('DUTRUN_BACKUP_PATH', storage_path('app/backups')),

    'backup_keep_days' => (int) env('DUTRUN_BACKUP_KEEP_DAYS', 14),

    'email_notifications' => (bool) env('DUTRUN_EMAIL_NOTIFICATIONS', true),

    'paystack_secret_key' => env('PAYSTACK_SECRET_KEY'),

    'paystack_public_key' => env('PAYSTACK_PUBLIC_KEY'),

    'verify_paystack_payments' => filter_var(
        env('DUTRUN_VERIFY_PAYSTACK_PAYMENTS', filled(env('PAYSTACK_SECRET_KEY'))),
        FILTER_VALIDATE_BOOL
    ),

    'remote_clock_in_timezone' => env('DUTRUN_REMOTE_CLOCK_IN_TIMEZONE', 'Africa/Lagos'),

    'remote_clock_in_url' => env('DUTRUN_REMOTE_CLOCK_IN_URL', rtrim(env('DUTRUN_ADMIN_URL', 'https://admin.dutrun.com.ng'), '/').'/#remote-clock-in'),

    'vapid' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:admin@dutrun.com.ng'),
    ],
];
