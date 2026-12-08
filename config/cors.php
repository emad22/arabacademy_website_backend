<?php

return [
    /*
    |--------------------------------------------------------------------------
    | External Embed Allowed Origins
    |--------------------------------------------------------------------------
    | Comma-separated list of external origins allowed on public GET endpoints.
    */
    'embed_allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('EMBED_ALLOWED_ORIGINS', ''))
    ))),
];
