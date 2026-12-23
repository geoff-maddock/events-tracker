<?php

return [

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
