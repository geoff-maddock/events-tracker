<?php

return [
    // Days after sending before a message with no reply shows up as a follow-up.
    'follow_up_days' => 14,

    // Days before an entity's contact discovery is run again.
    'recheck_days' => 90,

    // Days a claim link stays valid.
    'claim_link_days' => 90,

    // Contact discovery fetch limits.
    'max_pages' => 6,
    'min_delay_ms' => 1000,
    'max_crawl_delay' => 10,
    'connect_timeout' => 5,
    'timeout' => 10,
    'max_bytes' => 1048576,
    'max_redirects' => 3,

    // Longest mailto: link, in characters, before the body is left out.
    'mailto_max_length' => 1900,

    // An address found on this many entities or more counts as shared.
    'shared_address_threshold' => 3,

    // Event window used to rank entities by popularity.
    'popularity_range' => '2-years',

    'user_agent' => 'ArcaneCityBot/1.0 (+https://arcane.city/about)',
];
