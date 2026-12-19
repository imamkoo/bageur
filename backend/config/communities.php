<?php

return [
    'enabled' => (bool) env('COMMUNITIES_ENABLED', false),
    'page_size' => 25,
    'maximum_name_length' => 255,
    'maximum_search_length' => 100,
];
