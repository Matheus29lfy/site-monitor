<?php

return [
    'expected_ips' => [
        '54.243.82.193',
        '3.89.13.179',
        '44.199.57.56',
    ],

    'vhosts_path' => '/home/sites/vhosts',

    'discord_webhook' => env('DISCORD_WEBHOOK', ''),

    // Lista padrão, sobrescreva via .env em MONITORED_DOMAINS (comma separated)
    'domains' => array_filter(array_map('trim', explode(',', env('MONITORED_DOMAINS', 'site.com.br,outrosite.com.br')))),
];
