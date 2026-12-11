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

    // Sending an outreach email from the app (the Send button on an email draft).
    // The button is hidden until from_address and reply_to are set. Replies go
    // to reply_to, and with bcc_reply_to a copy of each message goes there too.
    'mail' => [
        'from_address' => env('OUTREACH_FROM_ADDRESS'),
        'from_name' => env('OUTREACH_FROM_NAME'),
        'reply_to' => env('OUTREACH_REPLY_TO'),
        'bcc_reply_to' => env('OUTREACH_BCC_REPLY_TO', true),
    ],

    // Longest mailto: link, in characters, before the body is left out.
    'mailto_max_length' => 1900,

    // An address found on this many entities or more counts as shared.
    'shared_address_threshold' => 3,

    // Event window used to rank entities by popularity.
    'popularity_range' => '2-years',

    // Local parts (before the @, lower-cased, +tag removed) that are never a person's address.
    'junk_local_parts' => [
        'noreply', 'no-reply', 'donotreply', 'do-not-reply', 'mailer-daemon', 'postmaster',
        'abuse', 'privacy', 'legal', 'dmca', 'webmaster', 'bounce', 'bounces', 'unsubscribe',
        'example', 'test', 'user', 'username', 'email', 'name', 'yourname', 'your-email', 'you',
    ],

    // Platform, tracking and placeholder domains; subdomains match too.
    'junk_domains' => [
        'bandcamp.com', 'linktr.ee', 'wix.com', 'wixpress.com', 'squarespace.com',
        'wordpress.com', 'wordpress.org', 'shopify.com', 'godaddy.com', 'secureserver.net',
        'sentry.io', 'sentry-next.wixpress.com', 'sentry.wixpress.com', 'cloudflare.com',
        'google.com', 'example.com', 'example.org', 'example.net', 'domain.com', 'email.com',
        'yourdomain.com', 'mysite.com',
    ],

    // File extensions that make an address a file name (logo@2x.png).
    'asset_extensions' => [
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'css', 'js', 'bmp', 'ico', 'avif',
        'mp3', 'mp4', 'woff', 'woff2', 'ttf', 'pdf',
    ],

    // Hosts the contact finder never requests; subdomains match too.
    'skip_hosts' => [
        'instagram.com', 'facebook.com', 'fb.me', 'fb.com', 'threads.net', 'twitter.com',
        'x.com', 'tiktok.com', 'youtube.com', 'youtu.be', 'linkedin.com', 'snapchat.com',
        'soundcloud.com', 'spotify.com', 'mixcloud.com', 'music.apple.com', 'bsky.app',
        'tumblr.com', 'pinterest.com', 'reddit.com', 'discord.com', 'discord.gg', 'patreon.com',
        'deezer.com', 'tidal.com', 'audiomack.com', 'last.fm', 'vimeo.com', 'twitch.tv',
        // Databases and listings that don't give a page's own contact details and
        // mostly refuse automated requests, so a search there only ever failed.
        // Old archive.org copies would only give addresses that are years out of date.
        'discogs.com', 'sonicbids.com', 'metal-archives.com', 'metalmusicarchives.com',
        'reverbnation.com', 'bandsintown.com', 'songkick.com', 'ra.co', 'residentadvisor.net',
        'setlist.fm', 'allmusic.com', 'wikipedia.org', 'archive.org',
    ],

    'user_agent' => 'ArcaneCityBot/1.0 (+https://arcane.city/about)',
];
