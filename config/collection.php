<?php

return [

    'defaults' => [
        'max_items' => (int) env('COLLECTION_DEFAULT_MAX_ITEMS', 2),
        'max_opinions' => (int) env('COLLECTION_DEFAULT_MAX_OPINIONS', 5),
    ],

    'limits' => [
        'max_items' => (int) env('COLLECTION_LIMIT_MAX_ITEMS', 20),
        'max_opinions' => (int) env('COLLECTION_LIMIT_MAX_OPINIONS', 100),
    ],

    'queue' => [
        'google_maps_timeout' => (int) env('GOOGLE_MAPS_JOB_TIMEOUT', 900),
        'youtube_timeout' => (int) env('YOUTUBE_JOB_TIMEOUT', 600),
        'tries' => 2,
        'backoff' => [30, 60],
    ],

    'apify' => [
        'poll_interval' => (int) env('APIFY_POLL_INTERVAL_SECONDS', 5),
        'poll_timeout' => (int) env('APIFY_POLL_TIMEOUT_SECONDS', 600),
    ],

    'youtube' => [
        'max_page_size' => 100,
        'search_candidates_limit' => (int) env('YOUTUBE_SEARCH_CANDIDATES_LIMIT', 50),
        'max_selected_videos' => (int) env('YOUTUBE_MAX_SELECTED_VIDEOS', 12),
        'min_comment_count' => (int) env('YOUTUBE_MIN_COMMENT_COUNT', 1),
    ],

    'relevance' => [
        'relevant_threshold' => 3,
        'uncertain_threshold' => 1,
    ],
];
