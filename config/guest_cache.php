<?php

/*
|--------------------------------------------------------------------------
| Page cache for first-time, signed-out visitors
|--------------------------------------------------------------------------
|
| App\Http\Middleware\CacheGuestPages keeps the finished HTML of these pages
| for a few minutes and serves it to requests that carry no session, which is
| most crawlers and everyone arriving from a search result or a shared link.
| Anyone with a session always gets a page built for them.
|
*/

return [

    'enabled' => env('GUEST_PAGE_CACHE', false),

    // seconds a page is kept; an edit to an event, artist, venue, series or tag drops it sooner
    'ttl' => (int) env('GUEST_PAGE_CACHE_SECONDS', 300),

    // list pages past this one are not kept, so walking every page can't fill the disk
    'max_page' => 20,

    // route names; "*" matches any part of one
    'routes' => [
        'home',
        'pages.popular',
        'events.index', 'events.show', 'events.upcoming', 'events.week', 'events.future',
        'entities.index', 'entities.show',
        'series.index', 'series.show',
        'tags.index', 'tags.show',
        'venue.*', 'artist.*', 'dj.*', 'producer.*', 'promoter.*', 'shop.*', 'band.*', 'visualist.*',
    ],
];
