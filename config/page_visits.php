<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Page changes without a full reload (#2607, phase 1)
    |--------------------------------------------------------------------------
    |
    | When on, a link from one listed page to another fetches the page and swaps
    | its body (Turbo Drive), so anything outside the body carries on. When off,
    | every link is an ordinary page load and Turbo is not downloaded.
    |
    | Before turning it on in production: in Google Analytics, under the web
    | stream's Enhanced measurement, "Page changes based on browser history
    | events" has to be off, or each page change is counted twice.
    |
    */

    'enabled' => (bool) env('PAGE_VISITS_ENABLED', false),

    /*
    | The pages it covers, as paths: * stands for one part of a path, ** for one
    | or more. A page that isn't listed loads as it always has. Before adding one,
    | read "Page visits" in CLAUDE.md: its scripts have to cope with it.
    */
    'pages' => [
        '',
        'home',
        'events', 'events/*',
        'events/tag/*', 'events/type/*', 'events/venue/*', 'events/series/*', 'events/related-to/*',
        'events/starting/*', 'events/upcoming/*', 'events/day/*', 'events/by-date/**',
        'series', 'series/*', 'series/tag/*', 'series/related-to/*',
        'entities', 'entities/*', 'entities/role/*', 'entities/type/*', 'entities/tag/*', 'entities/alias/*',
        'artist', 'artist/*', 'band', 'band/*', 'dj', 'dj/*', 'producer', 'producer/*', 'promoter', 'promoter/*',
        'shop', 'shop/*', 'venue', 'venue/*', 'visualist', 'visualist/*',
        'tags', 'tags/*',
        'calendar', 'calendar/**', 'tag-calendar',
        'radar',
        'search',
    ],

    // what the patterns above take in but isn't one of those pages: forms, downloads, feeds, other layouts
    'except' => [
        'events/apply-filter', 'events/attending', 'events/brief-text', 'events/create', 'events/create-series',
        'events/create-thread', 'events/export', 'events/export-attending', 'events/feed', 'events/graph',
        'events/ical', 'events/poster',
        'series/apply-filter', 'series/create', 'series/createOccurrence', 'series/export',
        'entities/apply-filter', 'entities/create', 'entities/quick-check',
        'tags/create',
    ],
];
