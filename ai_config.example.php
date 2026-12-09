<?php
// Copy to ai_config.php. The API token stays server-side; do not place it in JavaScript.
return [
    'provider' => 'cloudflare_workers_ai',
    'account_id' => '',
    'api_token' => '',
    'image_model' => '@cf/black-forest-labs/flux-2-klein-4b',
    'recommendation_model' => '@cf/meta/llama-4-scout-17b-16e-instruct',
    'timeout_seconds' => 240,
];
