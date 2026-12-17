<?php

namespace App\Services\Posters;

use App\Models\Event;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Turns a list of events into a Poster: its public upcoming events, a few of
 * them featured. A poster is made to be saved and posted elsewhere, so it only
 * ever holds public events and public venues, whoever asks for it.
 */
class PosterBuilder
{
    /** How many events a poster features. */
    public const FEATURED = 5;

    /** The most events a hand-picked poster takes. */
    public const MAX_PICKED = 12;

    /** Characters per line of an event's name, and lines at most. */
    private const LINE_CHARS = 24;

    private const MAX_LINES = 3;

    /**
     * @param Builder<Event> $events the list, before visibility and dates
     * @param array{0: string, 1: string}|null $range the dates the list covers, when it is a window
     */
    public function build(Builder $events, string $title, string $kicker, string $backUrl, string $backLabel, ?array $range = null): Poster
    {
        $today = Carbon::today();
        $upcoming = fn () => (clone $events)->public()->occurringBetween($today)->reorder();

        $total = $upcoming()->count('events.id');

        $featured = $upcoming()
            ->withNextStart($today)
            ->withCount('attendees')
            ->withExists(['photos as has_photo' => fn ($q) => $q->where('photos.is_primary', 1)])
            ->with(['venue', 'photos', 'tags'])
            ->orderByDesc('attendees_count')
            ->orderByDesc('has_photo')
            ->orderBy('events.start_at')
            ->limit(self::FEATURED)
            ->get()
            ->sortBy(fn (Event $event) => $this->startOf($event)?->getTimestamp())
            ->values();

        return new Poster(
            title: $title,
            kicker: $kicker,
            range: $this->rangeLabel($range, $featured->map(fn (Event $event) => $this->startOf($event))->filter()->all()),
            featured: $featured->map(fn (Event $event) => $this->featuredEvent($event))->all(),
            total: $total,
            more: max(0, $total - $featured->count()),
            backUrl: $backUrl,
            backLabel: $backLabel,
            filename: 'arcane-city-'.(Str::slug($title) ?: 'poster').'.png',
            tags: $featured->flatMap(fn (Event $event) => $event->tags->pluck('slug'))->countBy()->sortDesc()->keys()->map(fn ($slug) => (string) $slug)->all(),
        );
    }

    /**
     * Event ids from a query string value such as "3,10,12": numbers only,
     * each once, in the order given, at most MAX_PICKED.
     *
     * @return array<int, int>
     */
    public function pickedIds(mixed $raw): array
    {
        $values = is_array($raw) ? $raw : explode(',', is_string($raw) ? $raw : '');

        $ids = [];
        foreach ($values as $value) {
            if (!is_string($value) && !is_int($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ('' === $value || !ctype_digit($value) || (int) $value < 1) {
                continue;
            }
            $ids[(int) $value] = (int) $value;
        }

        return array_slice(array_values($ids), 0, self::MAX_PICKED);
    }

    /**
     * @return array{id: int, name: string, lines: array<int, string>, dow: string, day: string, month: string, time: ?string, venue: ?string, age: ?string, photo: ?string, url: string}
     */
    private function featuredEvent(Event $event): array
    {
        $start = $this->startOf($event) ?? Carbon::today();
        $minAge = $event->min_age;

        return [
            'id' => (int) $event->id,
            'name' => (string) $event->name,
            'lines' => $this->lines((string) $event->name),
            'dow' => strtoupper($start->format('D')),
            'day' => $start->format('j'),
            'month' => strtoupper($start->format('M')),
            'time' => $event->isAllDay() ? null : $start->format('00' === $start->format('i') ? 'g A' : 'g:i A'),
            'venue' => $event->publicVenue()?->name,
            'age' => null !== $minAge && $minAge > 0 ? $minAge.'+' : null,
            'photo' => $event->getPrimaryPhoto() ? route('posters.photo', ['event' => $event->id]) : null,
            'url' => route('events.show', ['event' => $event->slug]),
        ];
    }

    /**
     * The name in capitals, wrapped to at most three lines; a name too long
     * for them ends in an ellipsis.
     *
     * @return array<int, string>
     */
    private function lines(string $name): array
    {
        $wrapped = explode("\n", wordwrap(mb_strtoupper(trim($name)), self::LINE_CHARS, "\n", true));
        if (count($wrapped) <= self::MAX_LINES) {
            return $wrapped;
        }

        $lines = array_slice($wrapped, 0, self::MAX_LINES);
        $last = mb_substr($lines[self::MAX_LINES - 1], 0, self::LINE_CHARS - 1);
        $lines[self::MAX_LINES - 1] = rtrim($last, " ,.:;-–").'…';

        return $lines;
    }

    private function startOf(Event $event): ?CarbonInterface
    {
        return $event->display_start_at ?? $event->start_at;
    }

    /**
     * "Dec 19", "Dec 17–29" or "Dec 30 – Jan 4".
     *
     * @param array{0: string, 1: string}|null $range
     * @param array<int, CarbonInterface> $dates
     */
    private function rangeLabel(?array $range, array $dates): string
    {
        if (null !== $range) {
            $first = Carbon::parse($range[0]);
            $last = Carbon::parse($range[1]);
        } elseif ([] !== $dates) {
            $first = min($dates);
            $last = max($dates);
        } else {
            return '';
        }

        if ($first->isSameDay($last)) {
            return $first->format('M j');
        }
        if ($first->isSameMonth($last, true)) {
            return $first->format('M j').'–'.$last->format('j');
        }

        return $first->format('M j').' – '.$last->format('M j');
    }
}
