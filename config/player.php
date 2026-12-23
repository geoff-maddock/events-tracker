<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Player bar (#2607, phase 2)
    |--------------------------------------------------------------------------
    |
    | When on, the Listen buttons open a player docked to the bottom of the page,
    | and /player is the same player in its own window. When off, they open the
    | older pop-out player. Music carries on across page changes only with
    | PAGE_VISITS_ENABLED on too (config/page_visits.php).
    |
    */

    'bar' => (bool) env('PLAYER_BAR_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Docked player trial (#2607, phase 0)
    |--------------------------------------------------------------------------
    |
    | Turns on /player-trial: a few plain pages with a bare player bar, to check
    | on real phones that music survives a page change. When false the pages are
    | a 404. Nothing on the site links to them, and they go away once the trial
    | has an answer.
    |
    */

    'trial' => env('PLAYER_TRIAL_ENABLED', false),

];
