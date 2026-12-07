<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Event;
use App\Models\EventShowing;
use App\Models\Location;
use Illuminate\Support\Facades\Storage;

/**
 * The one place that maps an Event onto a schema.org Event node.
 *
 * Four templates grew their own copy of this mapping — the event detail page,
 * venue/artist pages, series subEvents, and the listing ItemList — and they had
 * drifted: the listing emitted four properties where the others emitted a
 * dozen, which is what Search Console reports as missing fields on
 * /events/this-week. They also disagreed about whether a Guarded venue's street
 * address is publishable. Every caller now shares this builder instead.
 *
 * Every recommended Event property Google lists is emitted for every event,
 * falling back to the best available stand-in rather than omitting the key.
 * Search Console counts each missing recommended field as an enrichment
 * warning per indexed item; the September 2026 export had ~3,300 of them,
 * almost all from organizers with no external link and venues with no
 * street address on file. The fallbacks are documented at each helper.
 *
 * Dates go through App\Services\EventTime rather than reading the cast Carbon
 * directly. config('app.timezone') is 'Etc/GMT+5', a fixed UTC-5 offset that never
 * observes daylight saving, so a Carbon taken straight off the model names an
 * instant an hour later than intended from March to November. That is invisible
 * while a value is only formatted for display, and wrong the moment it leaves
 * the app as an absolute instant — which is exactly what JSON-LD is.
 */
class EventSchema
{
    public const CONTEXT = 'https://schema.org';

    /** Every venue listed here prices in USD; see offers(). */
    public const CURRENCY = 'USD';

    /** Performers emitted per event on listing pages, where a page holds 48 of them. */
    public const LISTING_PERFORMER_LIMIT = 5;

    /** Performers emitted on a single-event page. */
    public const DETAIL_PERFORMER_LIMIT = 10;

    /**
     * The site-wide promo image, already the default og:image in the layout.
     * Last resort for an event with no flyer whose series and venue have no
     * photo either.
     */
    public const DEFAULT_IMAGE_PATH = '/images/arcane-city-promo.jpg';

    /**
     * Upcoming showings of a short run given a subEvent each on its own page
     * (#2375), the same cap SeriesSchema's subEvents work under in practice.
     */
    public const SUBEVENT_LIMIT = 10;

    /**
     * A standalone Event document, for a page whose subject is one event.
     *
     * @return array<string, mixed>
     */
    public static function document(Event $event, int $performerLimit = self::DETAIL_PERFORMER_LIMIT): array
    {
        $document = ['@context' => self::CONTEXT] + self::forEvent($event, $performerLimit);

        if ([] !== ($subEvents = self::showingSubEvents($event))) {
            $document['subEvent'] = $subEvents;
        }

        return $document;
    }

    /**
     * A short run's upcoming dates as Event nodes (#2375): the run's own node
     * with each showing's dates, since a subEvent Google indexes is held to
     * the same recommended fields. Empty for a single-date event.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function showingSubEvents(Event $event): array
    {
        if (!$event->isMultiDate()) {
            return [];
        }

        $showings = $event->remainingOccurrences()->take(self::SUBEVENT_LIMIT);
        if ($showings->isEmpty()) {
            return [];
        }

        $base = self::forEvent($event, self::LISTING_PERFORMER_LIMIT);

        return $showings->map(function (EventShowing $showing) use ($base): array {
            $node = $base;
            $node['startDate'] = EventTime::occurrenceStartsAt($showing)?->toAtomString();
            $node['endDate'] = EventTime::occurrenceEndsAt($showing)?->toAtomString();

            return $node;
        })->values()->all();
    }

    /**
     * The Event node, with no @context — for embedding in an ItemList, a
     * venue's event[] array or a series' subEvent[] array.
     *
     * Relations read here: photos, visibility, venue.locations, venue.links,
     * promoter.links, entities.roles, entities.links. The helpers this calls
     * all short-circuit on relationLoaded(), so callers rendering many events
     * should eager load them — see EventsController::cardEventEagerLoad().
     * The series relation (and venue/series photos) are only read on the
     * fallback paths for an event with no photo or no promoter and venue,
     * which is rare enough not to warrant an eager load of its own.
     *
     * @return array<string, mixed>
     */
    public static function forEvent(Event $event, int $performerLimit = self::DETAIL_PERFORMER_LIMIT): array
    {
        $url = route('events.show', $event->slug);

        $node = [
            '@type' => 'Event',
            'name'  => $event->name,
            'url'   => $url,
        ];

        // An event with no start_at is already unpublishable as an Event;
        // omit the key rather than emit a null, which reads as a malformed
        // date rather than an absent one.
        if ($event->isAllDay()) {
            // days and no times: schema.org takes a plain date (#2531)
            $node['startDate'] = $event->start_at->format('Y-m-d');
            $node['endDate'] = $event->end_at->format('Y-m-d');
        } else {
            if ($startDate = EventTime::startsAt($event)) {
                $node['startDate'] = $startDate->toAtomString();
            }

            // a short run spans its first showing to the end of its last (#2375)
            if ($endDate = EventTime::lastEndsAt($event)) {
                $node['endDate'] = $endDate->toAtomString();
            }
        }

        $node['eventAttendanceMode'] = self::CONTEXT.'/OfflineEventAttendanceMode';
        $node['eventStatus'] = self::eventStatus($event);
        $node['image'] = [self::image($event)];
        $node['description'] = self::description($event);
        $node['location'] = self::location($event->venue);
        $node['offers'] = self::offers($event, $url);
        $node['performer'] = self::performers($event, $performerLimit);

        if ($organizer = self::organizer($event)) {
            $node['organizer'] = $organizer;
        }

        return $node;
    }

    /**
     * Cancellation is recorded two ways and either one counts. There is no
     * postponed concept in the schema, so everything else is scheduled.
     */
    protected static function eventStatus(Event $event): string
    {
        $cancelled = null !== $event->cancelled_at
            || 'Cancelled' === $event->visibility?->name;

        return self::CONTEXT.($cancelled ? '/EventCancelled' : '/EventScheduled');
    }

    /**
     * The event's own flyer, else the series' image, else the venue's, else
     * the site promo image. Google wants a relevant image on every Event and
     * a generic one only clears the warning — the flyer is what improves the
     * result — but an absent image is the worst of the options.
     */
    protected static function image(Event $event): string
    {
        if ($path = $event->getPrimaryPhotoPath()) {
            return $path;
        }

        $photo = $event->series?->getPrimaryPhoto() ?? $event->venue?->getPrimaryPhoto();

        if ($photo) {
            return Storage::disk('external')->url($photo->getStoragePath());
        }

        return url(self::DEFAULT_IMAGE_PATH);
    }

    /**
     * Prefer the short blurb; fall back to the long description. Both may hold
     * markup, which schema.org descriptions should not. An event with no copy
     * at all gets a sentence built from what is known about it, so the field
     * is never absent.
     */
    protected static function description(Event $event): string
    {
        $text = $event->short ?: $event->description;

        if (null !== $text && '' !== trim($text)) {
            $clean = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');

            if ('' !== $clean) {
                return $clean;
            }
        }

        $sentence = $event->name;

        if ($event->venueLabel()) {
            $sentence .= ' at '.$event->venueLabel();
        }

        if ($startsAt = EventTime::startsAt($event)) {
            $lastStartsAt = $event->isMultiDate() ? EventTime::toInstant($event->last_start_at) : null;

            $sentence .= null === $lastStartsAt
                ? ' on '.$startsAt->format('l, F j, Y')
                // a short run: its first and last dates, each with its year across New Year
                : ' from '.$startsAt->format($startsAt->year === $lastStartsAt->year ? 'l, F j' : 'l, F j, Y')
                    .' to '.$lastStartsAt->format('l, F j, Y');
        }

        return $sentence.'.';
    }

    /**
     * The venue as a Place. Always carries a PostalAddress: the full street
     * address when one is on file and publishable, otherwise the city level,
     * which is still what Google asks for and beats nothing. Roughly a fifth
     * of listed venues have no Location row at all.
     *
     * @return array<string, mixed>
     */
    public static function location(?Entity $venue): array
    {
        if (null === $venue) {
            // Everything published here is a Pittsburgh event, so a venueless
            // listing is still locatable to the city.
            return [
                '@type'   => 'Place',
                'name'    => 'TBA',
                'address' => self::postalAddress(null),
            ];
        }

        $place = [
            '@type' => 'Place',
            'name'  => $venue->name,
            'url'   => route('entities.show', $venue->slug),
        ];

        $location = $venue->getPrimaryLocation();

        // A Guarded address is deliberately withheld from crawlers — same rule
        // EntitySchema::document() applies to the venue's own page. Nothing about
        // it is published, not even the city, so the node cannot be used to
        // narrow the venue down.
        if ($location && $location->isAddressGuarded()) {
            return $place;
        }

        $place['address'] = self::postalAddress($location);

        return $place;
    }

    /**
     * A PostalAddress from a Location, or the city-level default when there
     * is no Location or it carries no street. Empty parts are omitted rather
     * than emitted as empty strings.
     *
     * The columns are free text and hold what a decade of hand entry put in
     * them: untrimmed values, 'USA' and 'United States' alongside 'US', and a
     * handful of rows with a ZIP code sitting in the state column. Google
     * wants an ISO 3166-1 alpha-2 country and reads addressRegion as a region,
     * so all three are normalised here rather than published as stored.
     *
     * @return array<string, string>
     */
    public static function postalAddress(?Location $location): array
    {
        $address = ['@type' => 'PostalAddress'];

        $street = trim((string) $location?->address_one);
        $city = trim((string) $location?->city);
        $region = trim((string) $location?->state);
        $postcode = trim((string) $location?->postcode);

        // A ZIP in the state column is a data-entry slip, not a region. Keep
        // the digits as the postal code when that field is empty, which is
        // how they got there.
        if ('' !== $region && ctype_digit($region)) {
            if ('' === $postcode) {
                $postcode = $region;
            }

            $region = '';
        }

        if ('' !== $street) {
            $address['streetAddress'] = $street;
        }

        $address['addressLocality'] = $city ?: 'Pittsburgh';
        $address['addressRegion'] = 2 === strlen($region) ? strtoupper($region) : ($region ?: 'PA');

        if ('' !== $postcode) {
            $address['postalCode'] = $postcode;
        }

        $address['addressCountry'] = self::countryCode(trim((string) $location?->country));

        return $address;
    }

    /**
     * An ISO 3166-1 alpha-2 country code. Only US spellings occur in the data;
     * anything else is passed through uppercased if it is already two letters,
     * and otherwise as stored, which is still better than guessing.
     */
    protected static function countryCode(string $country): string
    {
        if ('' === $country) {
            return 'US';
        }

        $normalised = strtolower(preg_replace('/[^a-z]/i', '', $country) ?? '');

        if (in_array($normalised, ['us', 'usa', 'unitedstates', 'unitedstatesofamerica'], true)) {
            return 'US';
        }

        return 2 === strlen($country) ? strtoupper($country) : $country;
    }

    /**
     * The ticket link, else the event's primary link, else its own page —
     * but only a link that is actually an absolute http(s) URL. Older rows
     * hold values like "Ticketfly.com" or "Admission: Free" from before the
     * form validated the field, and Search Console flags those as invalid.
     *
     * priceCurrency is unconditional: every offer on this site is priced in
     * USD whether or not the amount is known, so stating the currency asserts
     * nothing that could be wrong and clears half of what Search Console
     * counts as an incomplete Offer.
     *
     * price is still only emitted when one is on file. Google renders a price
     * of 0 as "Free", and most events with no recorded price are ticketed
     * shows whose price simply was not entered — advertising those as free is
     * worse than the remaining warning. A blank price is stored as null and
     * a price of 0 as 0 (#2261; it used to be nulled too), so a free show is
     * published with price 0, which Google shows as "Free".
     *
     * @return array<string, mixed>
     */
    protected static function offers(Event $event, string $eventUrl): array
    {
        $offer = [
            '@type'         => 'Offer',
            'url'           => self::validUrl($event->ticket_link) ?? self::validUrl($event->primary_link) ?? $eventUrl,
            'priceCurrency' => self::CURRENCY,
            'availability'  => self::CONTEXT.'/InStock',
        ];

        $price = $event->door_price ?? $event->presale_price;

        if (null !== $price && '' !== $price) {
            $offer['price'] = (string) $price;
        }

        if ($validFrom = EventTime::toInstant($event->created_at)) {
            $offer['validFrom'] = $validFrom->toAtomString();
        }

        return $offer;
    }

    /**
     * The value if it is an absolute http or https URL, otherwise null.
     * filter_var rejects non-ASCII hosts, which also catches the homoglyph
     * domains that Search Console reports as invalid.
     */
    public static function validUrl(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $value = trim($value);

        if ('' === $value || false === filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $value : null;
    }

    /**
     * Related dj/band/producer entities, falling back to the event itself so
     * the property is never empty — Google treats a performerless Event as
     * incomplete.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function performers(Event $event, int $limit): array
    {
        $performers = [];

        foreach ($event->performerEntities($limit) as $entity) {
            $performers[] = self::performer($entity);
        }

        if (!empty($performers)) {
            return $performers;
        }

        $fallback = ['@type' => 'PerformingGroup', 'name' => $event->name];
        if ($url = self::validUrl($event->primary_link)) {
            $fallback['url'] = $url;
        }

        return [$fallback];
    }

    /**
     * A performing entity as a PerformingGroup with its own page as the url
     * when it has no external link.
     *
     * @return array<string, string>
     */
    public static function performer(Entity $entity): array
    {
        return [
            '@type' => 'PerformingGroup',
            'name'  => $entity->name,
            'url'   => self::entityUrl($entity),
        ];
    }

    /**
     * The promoter runs the show; absent one, the venue is the closest thing
     * to an organizer we can name; absent both, the series the event belongs
     * to may name either.
     *
     * @return array<string, mixed>|null
     */
    protected static function organizer(Event $event): ?array
    {
        $entity = $event->promoter
            ?: $event->venue
            ?: $event->series?->promoter
            ?: $event->series?->venue;

        if (null === $entity) {
            return null;
        }

        return self::organization($entity);
    }

    /**
     * An entity as an Organization with a url that is always present.
     *
     * @return array<string, string>
     */
    public static function organization(Entity $entity): array
    {
        return [
            '@type' => 'Organization',
            'name'  => $entity->name,
            'url'   => self::entityUrl($entity),
        ];
    }

    /**
     * The entity's own site when it has a valid primary link, else its page
     * here. Search Console's single largest warning was organizers with a
     * name and no url: most venues and promoters have no primary link set,
     * and their arcane.city page is a real, crawlable url for them.
     */
    public static function entityUrl(Entity $entity): string
    {
        return self::validUrl($entity->primaryLink()?->url) ?? route('entities.show', $entity->slug);
    }
}
