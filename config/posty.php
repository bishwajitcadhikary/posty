<?php

return [

    'telegram' => [
        'default_bot_token' => env('POSTY_SYSTEM_TELEGRAM_BOT_TOKEN'),
        'default_bot_name' => env('POSTY_SYSTEM_TELEGRAM_BOT_NAME', 'PostyBot'),
        'webhook_secret' => env('POSTY_TELEGRAM_WEBHOOK_SECRET'),
        'pairing_ttl_minutes' => 15,
    ],

    'browsershot' => [
        'node_binary' => env('BROWSERSHOT_NODE_BINARY'),
        'chrome_path' => env('BROWSERSHOT_CHROME_PATH'),
    ],

    'defaults' => [
        'approval_timeout_hours' => 6,
        'ai_monthly_spend_cap_usd' => 1.00,
        'ai_warning_threshold_percent' => 80,
        'max_nested_reply_depth' => 0,
        'daily_new_post_limit' => 2,
        'quiet_hours_start' => '00:00',
        'quiet_hours_end' => '07:00',
        'timezone' => 'UTC',
        'gap_fill_interval_minutes' => 15,
        'reply_max_sentences' => 2,
        'post_max_characters' => 500,
        'default_language' => 'en',
        'evergreen_recycle_min_age_days' => 60,
    ],

    'horizon' => [
        'admin_emails' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('HORIZON_ADMIN_EMAILS', '')),
        ))),
    ],

    'oauth' => [
        'refresh_ahead_days' => 7,
    ],

];
