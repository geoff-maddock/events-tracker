<?php

namespace App\Services\Calendar;

use Eluceo\iCal\Domain\Entity\Calendar;
use Eluceo\iCal\Domain\Entity\Event as iCalEvent;
use Eluceo\iCal\Domain\ValueObject\Organizer;
use Eluceo\iCal\Domain\ValueObject\Uri;
use Eluceo\iCal\Domain\ValueObject\EmailAddress;
use Eluceo\iCal\Domain\ValueObject\Location;
use Eluceo\iCal\Domain\ValueObject\UniqueIdentifier;
use Eluceo\iCal\Presentation\Factory\CalendarFactory;
use Eluceo\iCal\Domain\ValueObject\TimeSpan;
use Eluceo\iCal\Domain\ValueObject\Date;
use Eluceo\iCal\Domain\ValueObject\MultiDay;
use Eluceo\iCal\Domain\ValueObject\Occurrence;
use Eluceo\iCal\Domain\ValueObject\DateTime;
use Eluceo\iCal\Domain\ValueObject\Attachment;
use Eluceo\iCal\Domain\Entity\TimeZone;
use App\Models\Event;
use App\Services\EventTime;
use DateTimeZone as PhpDateTimeZone;
use Storage;
use DateTimeImmutable;
use DateInterval;


/**
 * Builds and exports ical calendar
 */
class ICalBuilder
{

    /**
     * Build iCal calendar from events
     * @param string $calendarName Name of the calendar file
     * @param $events Array of Event models
     * @return string The iCal formatted calendar
     */
    public function buildCalendar(string $calendarName, $events): string
    {
        // create a calendar object
        $vCalendar = new Calendar([]);

        // Deliberately no date_default_timezone_set() here. It used to set the
        // process default for the rest of the request, so unrelated code read
        // dates differently depending on whether anyone had downloaded a
        // calendar. EventTime carries the zone explicitly instead.

        // specify local time zone
        $phpDateTimeZone = new PhpDateTimeZone(EventTime::ZONE);
        $utcTimeZone = new PhpDateTimeZone('UTC');

        $oldestTime = new DateTimeImmutable('now', $phpDateTimeZone);
        $latestTime = new DateTimeImmutable('now', $phpDateTimeZone);

        // create an empty array to store the events
        $vEvents = [];

        // loop over events
        foreach ($events as $event) {
            // use the route for the event as the unique id
            $uniqueId = route('events.show', ['event' => $event]);

            // update oldest time
            if ($event->updated_at < $oldestTime) {
                $oldestTime = $event->updated_at;
            }

            // what every date of the event shares, worked out once
            $details = $this->details($event, $uniqueId);

            // One VEVENT per date: a short run's showings each get their own
            // (#2375). The first date keeps the event's UID, so the entry a
            // subscribed calendar already has stays the same item; each later
            // showing's UID adds its start, which is stable across edits.
            foreach ($event->occurrences() as $occurrence) {
                $uid = $occurrence->start_at->equalTo($event->start_at)
                    ? $uniqueId
                    : $uniqueId.'#'.$occurrence->start_at->format('Ymd\THis');

                // EventTime reinterprets the naive stored wall-clock value in
                // America/New_York, and falls back to a 4-hour duration when the
                // date has no end_at.
                $start = new DateTime(EventTime::occurrenceStartsAt($occurrence), true);
                $end = new DateTime(EventTime::occurrenceEndsAt($occurrence), true);

                // update latest time
                if ($start->getDateTime() > $latestTime) {
                    $latestTime = $end->getDateTime();
                }

                // days and no times: whole-day dates, not midnight to 23:59 (#2531)
                $span = $event->isAllDay()
                    ? new MultiDay(new Date($event->start_at), new Date($event->end_at))
                    : new TimeSpan($start, $end);

                $vEvents[] = $this->vEvent(new UniqueIdentifier($uid), $span, $details);
            }
        }

        // move the oldest time back 1 month
        $oldestTime->sub(new DateInterval('P1M'));

        $timeZone = TimeZone::createFromPhpDateTimeZone(
            $phpDateTimeZone,
            $oldestTime,
            $latestTime,
        );

        $vCalendar->addTimeZone($timeZone);

        // add all events to the calendar
        foreach ($vEvents as $vEvent) {
            $vCalendar->addEvent($vEvent);
        }

        $componentFactory = new CalendarFactory();
        $calendarComponent = $componentFactory->createCalendar($vCalendar);

        // Set the headers
        header('Content-type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$calendarName.'"');

        return $calendarComponent;
    }

    /**
     * The parts of a VEVENT that are the same for every date of $event.
     *
     * @return array{summary: string, description: string, updated: DateTime, url: Uri, location: Location|null, organizer: Organizer|null, attachment: Attachment|null}
     */
    private function details(Event $event, string $eventUrl): array
    {
        // set up the venue location
        $location = $event->venueLabel() ? new Location($this->venueLine($event)) : null;

        // the promoter's first public contact with an email address is the organizer:
        // the file is handed on and fetched anonymously, whoever asked for it
        $organizer = null;
        foreach ($event->promoter?->contactsVisibleTo(null) ?? [] as $contact) {
            if ($contact->email) {
                $organizer = new Organizer(
                    new EmailAddress($contact->email),
                    $event->promoter->name,
                    new Uri($eventUrl),
                    new EmailAddress($contact->email)
                );

                break;
            }
        }

        // the primary image as a url attachment
        $attachment = null;
        $photo = $event->getPrimaryPhoto();
        if ($photo) {
            $attachment = new Attachment(
                new Uri(Storage::disk('external')->url($photo->getStoragePath())),
                'image/jpeg'
            );
        }

        return [
            'summary' => (string) $event->name,
            'description' => $event->description ? $event->description : '',
            'updated' => new DateTime($event->updated_at, true),
            'url' => new Uri($this->linkUrl($event->primary_link, $eventUrl)),
            'location' => $location,
            'organizer' => $organizer,
            'attachment' => $attachment,
        ];
    }

    /**
     * A VEVENT URL has to pass filter_var(..., FILTER_VALIDATE_URL) or
     * eluceo/ical's Uri constructor throws "X is no valid URI". primary_link
     * is validated as http/https on write today, but legacy and imported rows
     * can still hold a schemeless value like "Example.org", which crashed the
     * whole feed (EVENTREPO-103). Use the link as given when it is already a
     * valid URL, try it with https:// prepended when it has no scheme, and
     * otherwise fall back to the event's own (always valid) URL.
     */
    private function linkUrl(?string $link, string $fallback): string
    {
        $link = trim((string) $link);

        if ('' === $link) {
            return $fallback;
        }

        if (false !== filter_var($link, FILTER_VALIDATE_URL)) {
            return $link;
        }

        if (!preg_match('#^[a-z][a-z0-9+.\-]*://#i', $link)) {
            $prefixed = 'https://'.$link;

            if (false !== filter_var($prefixed, FILTER_VALIDATE_URL)) {
                return $prefixed;
            }
        }

        return $fallback;
    }

    /**
     * The venue's name, followed by its street address when that may be
     * given out: the venue is one anyone can see, and its first location is
     * not a guarded one. Only when the caller loaded the locations, so a feed
     * of many events doesn't query for each (#2530).
     */
    private function venueLine(Event $event): string
    {
        $line = (string) $event->venueLabel();

        $venue = $event->publicVenue();
        if (null === $venue || !$venue->relationLoaded('locations')) {
            return $line;
        }

        $place = $venue->locations->first();
        if (null === $place || $place->isAddressGuarded()) {
            return $line;
        }

        $address = implode(', ', array_filter([
            $place->address_one,
            $place->city,
            trim($place->state.' '.$place->postcode),
        ]));

        return '' === $address ? $line : $line.', '.$address;
    }

    /**
     * One VEVENT: a date of an event, with the details from details().
     *
     * @param array{summary: string, description: string, updated: DateTime, url: Uri, location: Location|null, organizer: Organizer|null, attachment: Attachment|null} $details
     */
    private function vEvent(UniqueIdentifier $uniqueIdentifier, Occurrence $occurrence, array $details): iCalEvent
    {
        $vEvent = new iCalEvent($uniqueIdentifier);

        $vEvent->setOccurrence($occurrence)
            ->setSummary($details['summary'])
            ->setDescription($details['description'])
            ->setUrl($details['url']);
        $vEvent->touch($details['updated']);

        if ($details['location']) {
            $vEvent->setLocation($details['location']);
        }

        if ($details['organizer']) {
            $vEvent->setOrganizer($details['organizer']);
        }

        if ($details['attachment']) {
            $vEvent->addAttachment($details['attachment']);
        }

        return $vEvent;
    }
}
