<?php

namespace App\Services\Integrations;

use App\Models\Entity;
use App\Models\Event;
use App\Models\Tag;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The caption text of an Instagram post about an event or an entity: the
 * details, then @handles and hashtags, then a line pointing to the bio link
 * (#2580). Instagram doesn't make an address in a caption clickable, so the
 * post's own page on the site isn't written out.
 */
class InstagramCaption
{
    /** Instagram's caption limit is 2,200; the optional parts of an event caption stop short of it. */
    private const EVENT_MAX_LENGTH = 2100;

    /** An entity's own link is added only while the caption is still this short. */
    private const ENTITY_LINK_BELOW_LENGTH = 258;

    /** How many upcoming events an entity caption lists. */
    private const ENTITY_UPCOMING_EVENTS = 9;

    /**
     * The line that sends a reader to the bio link, for any event. One more,
     * naming the venue, joins them when the venue has a public page.
     */
    private const EVENT_CALLS_TO_ACTION = [
        "Link in bio for this week's shows.",
        'See everything on this weekend: link in bio.',
        'Get a weekly email of shows from the venues and artists you follow: link in bio.',
    ];

    /**
     * $showingsListed caps how many of a short run's dates are written out.
     * $callToAction is off for a post that lists several events and has one line for them all.
     */
    public static function forEvent(Event $event, int $showingsListed = 20, bool $callToAction = true): string
    {
        // a short run leads with its next date (#2375)
        $start = $event->display_start_at ?? $event->start_at;

        // the date and name are always included
        $caption = $start->format('l F jS Y').' | '.$event->name;

        if (!empty($event->series_id)) {
            $caption .= ' '.$event->series->name.' series';
        }

        $caption .= ' '.$event->eventType->name;

        if ($event->venueLabel()) {
            $caption .= ' at '.$event->venueLabel();
        }

        $caption .= ' at '.$start->format('gA');

        // the door price ("Free" for 0)
        if ($price = $event->doorPriceLabel()) {
            $caption .= ' '.$price;
        }

        // every date a short run has left, in the one post (#2375)
        if ($dates = $event->showtimesSummary($showingsListed)) {
            $caption .= "\nShowings: ".$dates."\n";
        }

        $caption .= ' '.$event->short;

        foreach ($event->entities as $entity) {
            $caption .= ' '.self::handleOrHashtag($entity);
        }

        $caption .= self::hashtags($event->tags)."\n";

        if ($callToAction) {
            $caption .= "\n".self::eventCallToAction($event)."\n";
        }

        // the ticket link and the description go in only when they fit
        if ($event->primary_link && strlen($caption) + strlen($event->primary_link) < self::EVENT_MAX_LENGTH) {
            $caption .= ' '.$event->primary_link;
        }

        if ($event->description && strlen($caption) + strlen($event->description) < self::EVENT_MAX_LENGTH) {
            $caption .= "\n\n-----\nMore info\n ".$event->description;
        }

        return $caption;
    }

    public static function forEntity(Entity $entity): string
    {
        $caption = "\n".$entity->name."\n";

        $caption .= $entity->entityType->name.' - '.$entity->getRoleString()."\n";

        $location = $entity->getPrimaryLocation();
        if ($location) {
            if (!empty($location->address_one)) {
                $caption .= $location->address_one;
            }

            foreach (['address_two', 'neighborhood', 'city', 'state', 'country'] as $part) {
                if (!empty($location->{$part})) {
                    $caption .= ' '.$location->{$part};
                }
            }

            $caption .= "\n\n";
        }

        if (!empty($entity->description)) {
            $caption .= $entity->description."\n";
        }

        $caption .= ' '.self::handleOrHashtag($entity);

        $caption .= self::hashtags($entity->tags)."\n";

        $caption .= "\n".self::followCallToAction($entity)."\n";

        $primaryLink = $entity->primaryLink();
        if ($primaryLink && strlen($caption) < self::ENTITY_LINK_BELOW_LENGTH) {
            $caption .= ' '.$primaryLink->url;
        }

        $events = $entity->futureEvents(self::ENTITY_UPCOMING_EVENTS)->items();
        if (count($events) > 0) {
            $caption .= "\n\nUpcoming Events:";
            foreach ($events as $event) {
                $caption .= "\n\n".$event->start_at->format('m/d').' '.$event->name.' at '.($event->venueLabel() ?? 'No venue specified');
            }
        }

        return $caption;
    }

    /**
     * Picked by the event's id, so posts take turns and one event's caption is
     * the same each time it is built.
     */
    private static function eventCallToAction(Event $event): string
    {
        $lines = self::EVENT_CALLS_TO_ACTION;

        if ($venue = $event->publicVenue()) {
            $lines[] = self::followCallToAction($venue);
        }

        return $lines[$event->id % count($lines)];
    }

    private static function followCallToAction(Entity $entity): string
    {
        return sprintf('Follow %s on %s: link in bio.', $entity->name, parse_url((string) config('app.url'), PHP_URL_HOST) ?: config('app.app_name'));
    }

    /**
     * An entity's Instagram @handle, or a hashtag of its slug when it has none.
     */
    private static function handleOrHashtag(Entity $entity): string
    {
        return !empty($entity->instagram_username)
            ? '@'.$entity->instagram_username
            : '#'.Str::studly($entity->slug);
    }

    /**
     * The tags as hashtags, the site's default hashtag, and the extra handles
     * and tags from config (app.instagram_additional_handles, comma separated).
     * Each one is led by a space.
     *
     * @param Collection<int, Tag> $tags
     */
    private static function hashtags(Collection $tags): string
    {
        $text = '';

        foreach ($tags as $tag) {
            $text .= ' #'.Str::studly($tag->name);
        }

        $text .= ' #'.config('app.default_hashtag');

        foreach (explode(',', (string) config('app.instagram_additional_handles')) as $handle) {
            $handle = trim($handle);
            if (!empty($handle)) {
                $text .= ' '.$handle;
            }
        }

        return $text;
    }
}
