<?php

return [
    /*
    | Public website (links in emails: articles, logo, "visit the journal").
    */
    'web_url' => rtrim(env('WEB_URL', 'https://foodstability.com'), '/'),

    /*
    | Bulk-send cap per day (posts + mailings share one counter). Newsletters go
    | out through the journal's Gmail SMTP account, which Google limits to about
    | 500 recipients a day; the default keeps ~100 spare for password resets,
    | verification and other website emails sent from the same account.
    */
    'daily_email_limit' => (int) env('DAILY_EMAIL_LIMIT', 400),

    /* Day boundary for the daily counter. */
    'timezone' => env('NEWSLETTER_TIMEZONE', 'Africa/Douala'),

    /* Pause between two emails of a batch, in microseconds. */
    'email_delay' => (int) env('NEWSLETTER_EMAIL_DELAY', 150000),

    /* Safety cap on emails sent by one HTTP request (the console sends 8). */
    'max_per_request' => 10,

    'brand' => [
        'name' => env('MAIL_FROM_NAME', 'Journal of Food Stability'),
        'logo_url' => env('NEWSLETTER_LOGO_URL', rtrim(env('WEB_URL', 'https://foodstability.com'), '/') . '/assets/images/jfs.png'),
        'contact_email' => env('NEWSLETTER_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'j.food.stability@gmail.com')),
    ],
];
