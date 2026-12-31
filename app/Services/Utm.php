<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Campaign tags for the links the site puts in its emails and social posts, so
 * Google Analytics can tell those visits from direct ones (#2579). How to read
 * them is in docs/analytics.md.
 */
class Utm
{
    public const AUTOPOST = 'autopost';

    public const DIGEST = 'digest';

    public const REMINDER = 'reminder';

    /** a new event, thread or post from something the member follows, or a change to an event they're going to */
    public const ALERT = 'alert';

    /** to the contacts of an artist's or venue's page */
    public const PAGE = 'page';

    /** the push of a year's Wrapped; the year follows it, as in wrapped2026 */
    public const WRAPPED = 'wrapped';

    public static function email(string $url, string $campaign): string
    {
        return self::tag($url, ['utm_source' => 'email', 'utm_medium' => 'email', 'utm_campaign' => $campaign]);
    }

    public static function instagram(string $url): string
    {
        return self::tag($url, ['utm_source' => 'instagram', 'utm_medium' => 'social', 'utm_campaign' => self::AUTOPOST]);
    }

    public static function discord(string $url, string $campaign): string
    {
        return self::tag($url, ['utm_source' => 'discord', 'utm_medium' => 'social', 'utm_campaign' => $campaign]);
    }

    /** Just where the visit came from, for a message with no room for the rest. */
    public static function discordSource(string $url): string
    {
        return self::tag($url, ['utm_source' => 'discord']);
    }

    /**
     * A link that already names its source is left as it is.
     *
     * @param array<string, string> $tags
     */
    private static function tag(string $url, array $tags): string
    {
        if (preg_match('/[?&]utm_source=/', $url) === 1) {
            return $url;
        }

        [$address, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return $address.(str_contains($address, '?') ? '&' : '?').http_build_query($tags)
            .($fragment === null ? '' : '#'.$fragment);
    }
}
