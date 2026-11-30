<?php

return [
    'refresh_lifetime_days' => (int) env(
        'REFRESH_TOKEN_LIFETIME_DAYS',
        30,
    ),
];
