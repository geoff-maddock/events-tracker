<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Series;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A series' Wrapped (#2524): the year of one recurring night, counted from
 * the public events listed under it and not from its schedule, so an edition
 * that was never listed isn't counted. See SubjectWrappedBuilder for what may
 * be in it.
 */
class SeriesWrappedBuilder extends SubjectWrappedBuilder
{
    /** Bumped when the payload's shape changes, so stored ones are rebuilt. */
    public const VERSION = 1;

    /** A monthly night that skipped a few still gets one. */
    public const MIN_EVENTS = 4;

    private Series $series;

    /**
     * @return array<string, mixed>
     */
    public function build(Series $series, int $year, ?CarbonImmutable $now = null): array
    {
        $this->series = $series;
        $this->begin($year, $now);

        $name = (string) $series->name;
        $url = route('series.show', ['series' => $series->slug]);
        $bills = $this->bills();
        $acts = $bills->map(fn (array $events) => count($events));
        $rooms = $this->venueCounts();
        $firsts = $this->firstTimers();
        // which year of the series this is, by the years it has a public event in
        $run = $this->perYear()->filter(fn (int $n) => $n > 0)->count();

        $nights = $this->nightsCard('On the calendar', '%s nights', ['An edition', 'Two or more', 'The longest run']);
        $act = $this->actCard('On the most editions', $bills);
        $followers = $this->followersCard('series', (int) $series->id);

        $cards = [
            $this->introCard(
                $name.', the year on Arcane City',
                $run > 1 ? sprintf('Year %s of %s. Every edition.', $this->word($run), $name) : 'Every edition.'
            ),
            $this->showsCard('Editions of '.$name, 'Its first year on the list.', 'edition this year', 'editions this year'),
            $nights,
            $this->rankedCard('Who came through', 1 === $acts->count() ? 'One act' : '%s acts', '%s was on the most: %s editions.', $acts),
            $act,
            $this->rollCard('New faces', '%s first-timers', sprintf('On a %s bill for the first time this year.', $name), $firsts, 'b'),
            $this->genresCard('The sound', 1 === $this->tagCounts()->count() ? 'One genre' : '%s genres', '%s was on %s of the editions.', $this->tagCounts()),
            $this->rankedCard('Home', 1 === $rooms->count() ? 'One room' : '%s rooms', '%s held the most: %s.', $rooms, [], $this->neighbourhoodFoot('of the editions'), 'y'),
            $this->weekCard('When it happens'),
            $this->crowdCard(),
            $followers,
            $this->aheadCard('Still to come'),
            $this->summaryCard($name, [
                [$this->events->count(), 'editions', 'edition'],
                [$run > 1 ? 'Year '.$run : null, 'on the list'],
                [$acts->count(), 'acts', 'act'],
                [$firsts->count(), 'first-timers', 'first-timer'],
                [$act['name'] ?? null, 'most editions'],
                [$followers['count'] ?? 0, 'new followers', 'new follower'],
                [$rooms->count(), 'rooms', 'room'],
            ], 'public listings of '.$name, $url),
        ];

        return $this->payload(self::VERSION, ['type' => 'series', 'id' => (int) $series->id, 'name' => $name, 'url' => $url], $cards);
    }

    /**
     * How many public events the series has in the year.
     */
    public function count(Series $series, int $year): int
    {
        $this->series = $series;

        return $this->countIn($year);
    }

    protected function eventQuery(): Builder
    {
        return Event::query()->where('events.series_id', $this->series->id);
    }
}
