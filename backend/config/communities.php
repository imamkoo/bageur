<?php

return [
    // COMMUNITIES_ENABLED adalah nama kanonis; COMMUNITY_REGISTRATION_ENABLED
    // dipertahankan sebagai alias agar .env lama tetap berfungsi.
    'enabled' => (bool) env('COMMUNITIES_ENABLED', (bool) env('COMMUNITY_REGISTRATION_ENABLED', false)),
    'page_size' => 25,
    'maximum_name_length' => 255,
    'maximum_search_length' => 100,
    'allocation_group_size' => 603,
];
