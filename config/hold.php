<?php

return [
    'ttl_seconds' => env('HOLD_TTL_SECONDS', 120),
    'expiry_batch' => env('HOLD_EXPIRY_BATCH', 100),
];
