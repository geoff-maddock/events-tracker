<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventShowing;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Turns an event's stored wall-clock times into real instants.
 *
 * events.start_at / end_at / door_at are stored naive and never converted on
 * the way in, so the value is a wall-clock reading with no zone attached. The
 * model casts it with config('app.timezone'), which is 'Etc/GMT+5' — and PHP treats
 * 'Etc/GMT+5' as a FIXED UTC-5 offset that never observes daylight saving. Pittsburgh
 * does: America/New_York is UTC-4 from March to November. So a Carbon taken
 * straight off the model names an instant an hour later than intended for most
 * of the year.
 *
 * That is invisible while the value is only ever formatted for display — 8 PM
 * is stored, 8 PM is printed, and the offset never comes up. It becomes wrong
 * the moment an absolute instant leaves the app and something else renders it:
 * a Discord <t:unix> tag, an iCal DTSTART. Those are the callers that belong
 * here.
 *
 * The API is another: a response gives each time as its real instant
 * (toInstant()), and a time that arrives carrying a zone or an offset is turned
 * back into the wall-clock reading before it is stored (localInput(), #2531).
 *
 * App\Services\Calendar\ICalBuilder and App\Enums\EventTimeWindow each worked
 * this out independently; this is the shared version. Deliberately free of
 * side effects — in particular it never calls date_default_timezone_set(),
 * which would change how the rest of the request reads dates.
 */
class EventTime
{
    /**
     * The zone the stored wall-clock values are written in. Never
     * config('app.timezone') — see the class docblock.
     */
    public const ZONE = 'America/New_York';

    /**
     * The attributes of an event, a showing or a series that hold a
     * wall-clock time.
     */
    public const FIELDS = ['soundcheck_at', 'door_at', 'start_at', 'end_at'];

    /**
     * The wall-clock times in validated input, ready to store. A plain
     * "2027-03-01 20:00:00" is already one and is left as it is. A value that
     * names its zone ("2027-03-02T01:00:00Z", "...-05:00") is an instant, so it
     * becomes the time a clock in Pittsburgh shows then. Storing its digits
     * unconverted put evening shows on the next day (#2531).
     *
     * @param  array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function localInput(array $input): array
    {
        foreach (self::FIELDS as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $input[$field] = self::toWallClock($input[$field]);
            }
        }

        return $input;
    }

    /**
     * One time from a request as the wall-clock reading to store.
     */
    public static function toWallClock(string $value): string
    {
        $parsed = date_parse($value);

        // no zone in the text (or not a date at all): nothing to convert
        if ($parsed['error_count'] > 0 || empty($parsed['is_localtime'])) {
            return $value;
        }

        return CarbonImmutable::parse($value)->setTimezone(self::ZONE)->format('Y-m-d H:i:s');
    }

    /**
     * Reinterpret a naive wall-clock value as the instant it actually names.
     */
    public static function toInstant(DateTimeInterface|string|null $value): ?CarbonImmutable
    {
        if (null === $value) {
            return null;
        }

        // Reduce to the wall-clock reading first. A value arriving as the
        // model's cast Carbon already carries the wrong fixed-offset zone, so
        // converting it would preserve the error — the digits are the only
        // trustworthy part.
        $naive = $value instanceof DateTimeInterface
            ? $value->format('Y-m-d H:i:s')
            : trim($value);

        if ('' === $naive) {
            return null;
        }

        return CarbonImmutable::parse($naive, self::ZONE);
    }

    public static function startsAt(Event $event): ?CarbonImmutable
    {
        return self::toInstant($event->start_at);
    }

    public static function doorsAt(Event $event): ?CarbonImmutable
    {
        return self::toInstant($event->door_at);
    }

    /**
     * end_at when set, otherwise start plus Event::DEFAULT_LENGTH hours.
     *
     * Mirrors Event::getDefaultEndTimeAttribute(), NOT getEndTimeAttribute() —
     * the latter returns null with no fallback, which is the wrong answer for
     * any caller that must emit an end time.
     */
    public static function endsAt(Event $event): ?CarbonImmutable
    {
        return self::toInstant($event->end_at)
            ?? self::startsAt($event)?->addHours(Event::DEFAULT_LENGTH);
    }

    /**
     * One date of an event, from Event::occurrences(): start_at itself or an
     * additional showing (#2375).
     */
    public static function occurrenceStartsAt(EventShowing $occurrence): ?CarbonImmutable
    {
        return self::toInstant($occurrence->start_at);
    }

    /**
     * That date's end_at when set, otherwise its start plus
     * Event::DEFAULT_LENGTH hours, as endsAt() does for the event.
     */
    public static function occurrenceEndsAt(EventShowing $occurrence): ?CarbonImmutable
    {
        return self::toInstant($occurrence->end_at)
            ?? self::occurrenceStartsAt($occurrence)?->addHours(Event::DEFAULT_LENGTH);
    }

    /**
     * When the event is over: the latest end of any of its dates, since an
     * opening night can run past a later showing's start. The same as
     * endsAt() for an event without additional showings.
     */
    public static function lastEndsAt(Event $event): ?CarbonImmutable
    {
        return $event->occurrences()
            ->map(fn (EventShowing $occurrence): ?CarbonImmutable => self::occurrenceEndsAt($occurrence))
            ->filter()
            ->max();
    }
}
