<?php

return [

    'client_id' => env('SHOPIFY_CLIENT_ID'),
    'client_secret' => env('SHOPIFY_CLIENT_SECRET'),
    'scopes' => env('SHOPIFY_SCOPES', 'read_themes,write_themes,read_products,read_content'),
    'api_version' => env('SHOPIFY_API_VERSION', '2026-01'),
    'app_embed_id' => env('SHOPIFY_APP_EMBED_ID'),

];
