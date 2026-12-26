<?php

/*
|--------------------------------------------------------------------------
| Help videos
|--------------------------------------------------------------------------
|
| The how-to videos on YouTube, shown on the help page and beside the
| things they explain (<x-help-video key="..." />). A video with no `id`
| shows nowhere, so its links appear only once it has been uploaded: put
| the YouTube video id (the part after watch?v=) in `id` to turn it on.
|
| title     what the link and the help page call it
| length    shown after the title, as m:ss
| portrait  recorded on a phone (9:16), so the help page embeds it narrow
|
| Listed in the order the help page lists them.
|
*/

return [
    'overview' => [
        'id' => null,
        'title' => 'Arcane City in 90 seconds',
        'length' => '1:30',
        'portrait' => true,
    ],
    'follow' => [
        'id' => null,
        'title' => 'Follow what you love',
        'length' => '1:30',
        'portrait' => true,
    ],
    'add-event' => [
        'id' => null,
        'title' => 'Add an event from its flyer',
        'length' => '4:00',
        'portrait' => false,
    ],
    'find-shows' => [
        'id' => null,
        'title' => 'Find a show: days, lists, posters and the calendar',
        'length' => '3:30',
        'portrait' => false,
    ],
    'your-page' => [
        'id' => null,
        'title' => 'Your artist or venue page, and claiming one',
        'length' => '3:30',
        'portrait' => false,
    ],
    'your-account' => [
        'id' => null,
        'title' => 'Your account: Radar, your shows and your emails',
        'length' => '2:30',
        'portrait' => false,
    ],
    'listen' => [
        'id' => null,
        'title' => "Listen to who's playing",
        'length' => '1:30',
        'portrait' => false,
    ],
    'series' => [
        'id' => null,
        'title' => 'Recurring nights as a series',
        'length' => '2:30',
        'portrait' => false,
    ],
    'wrapped' => [
        'id' => null,
        'title' => 'Wrapped: your year in shows',
        'length' => '1:30',
        'portrait' => true,
    ],
    'api' => [
        'id' => null,
        'title' => 'Using the API',
        'length' => '3:00',
        'portrait' => false,
    ],
];
