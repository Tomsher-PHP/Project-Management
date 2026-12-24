<?php

return [

    'session' => [
        'cookie' => 'customer_portal_session',
        'path' => '/c-portal',
        'lifetime' => 120,
    ],

    'authentication' => [
        'guard' => 'customer',
        'max_login_attempts' => 5,
        'login_decay_seconds' => 60,
    ],

    'password_reset' => [
        'otp_length' => 6,
        'otp_expiry_minutes' => 5,
        'max_verification_attempts' => 5,
        'resend_interval_seconds' => 60,
        'max_requests_per_hour' => 5,
        'reset_token_expiry_minutes' => 10,
        'retention_days' => 7,
    ],

    'notifications' => [
        'dropdown_limit' => 10,
        'pagination_limit' => 20,
        'polling_interval_ms' => 60000,
        'retention_days' => 90,
        'queue_connection' => env('CUSTOMER_PORTAL_QUEUE_CONNECTION'),
        'queue' => env('CUSTOMER_PORTAL_QUEUE', 'default'),
        'tries' => 3,
        'backoff' => [10, 30, 60],
        'timeout' => 30,
        'email' => [
            'enabled' => env('CUSTOMER_PORTAL_NOTIFICATION_EMAIL_ENABLED', true),
            'types' => [
                'ticket.created' => true,
                'ticket.reply' => true,
                'ticket.status_changed' => true,
                'ticket.reopened' => true,
                'project.published' => true,
                'project.status_changed' => true,
                'project.stage_changed' => true,
            ],
        ],
    ],

];
