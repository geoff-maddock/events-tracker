<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * An entity's Wrapped (#2522): the year of the public events it held, put on
 * or played. One story, told as a venue's, a promoter's or an act's depending
 * on which the entity mostly was that year.
 *
 * Its owners watch it and can make it public, so it holds nothing an
 * outsider couldn't be shown: see SubjectWrappedBuilder.
 */
class EntityWrappedBuilder extends SubjectWrappedBuilder
{
    /** Bumped when the payload's shape changes, so stored ones are rebuilt. */
    public const VERSION = 1;

    private Entity $entity;

    /**
     * @return array<string, mixed>
     */
    public function build(Entity $entity, int $year, ?CarbonImmutable $now = null): array
    {
        $this->entity = $entity;
        $this->begin($year, $now);

        $id = (int) $entity->id;
        $name = (string) $entity->name;
        $url = route('entities.show', ['entity' => $entity->slug]);
        $mode = $this->mode();

        // everyone else on the year's bills, and the rooms and promoters that aren't the entity itself
        $bills = $this->bills([$id]);
        $acts = $bills->map(fn (array $events) => count($events));
        $rooms = $this->venueCounts()->except([$id]);
        $promoters = $this->promoterCounts()->except([$id]);
        $newRooms = array_diff_key($this->newVenues(), [$id => true]);
        $firsts = 'act' === $mode ? collect() : $this->firstTimers([$id]);
        // a series counts as a regular thing from its second night
        $series = $this->seriesCounts()->filter(fn (int $n) => $n >= 2);

        $words = [
            'venue' => [
                'intro' => sprintf('Every night at %s.', $name),
                'shows' => 'At '.$name,
                'acts' => ['Who played', '%s acts', '%s played the most: %s times.'],
                'firsts' => sprintf('On a bill at %s for the first time this year.', $name),
                'promoters' => 'Who booked the room',
                'genres' => 'The sound of the room',
                'series' => 'Regular nights',
                'counted' => 'public listings at '.$name,
            ],
            'promoter' => [
                'intro' => sprintf('Every show %s put on.', $name),
                'shows' => $name.' put on',
                'acts' => ['Who they booked', '%s acts', '%s was booked the most: %s times.'],
                'firsts' => sprintf('Booked by %s for the first time this year.', $name),
                'promoters' => 'Who they worked with',
                'genres' => 'The sound',
                'series' => 'Their nights',
                'counted' => 'public listings by '.$name,
            ],
            'act' => [
                'intro' => sprintf('Every bill with %s on it.', $name),
                'shows' => $name.' played',
                'acts' => ['Shared bills', '%s acts', '%s shared the most: %s bills.'],
                'firsts' => '',
                'promoters' => 'Who booked them',
                'genres' => 'Billed as',
                'series' => 'Residencies',
                'counted' => 'public listings with '.$name,
            ],
        ][$mode];

        $nights = $this->nightsCard('Nights on', '%s nights');
        $followers = $this->followersCard('entity', $id);
        $topAct = $bills->isNotEmpty() ? $this->entities([$bills->keys()->first()])->first() : null;

        $cards = [
            $this->introCard($name.', the year on Arcane City', $words['intro']),
            $this->showsCard($words['shows']),
            $this->monthsCard('The season', '%s was the busiest', '%2$s shows that month.', $this->eventsByMonth()),
            $nights,
            'venue' === $mode ? null : $this->rankedCard(
                'act' === $mode ? 'Rooms played' : 'Rooms used',
                1 === $rooms->count() ? 'One room' : '%s rooms',
                count($newRooms) > 0 ? ucfirst($this->word(count($newRooms))).' of them for the first time. %s held the most: %s.' : '%s held the most: %s.',
                $rooms,
                $newRooms,
                $this->neighbourhoodFoot('of the shows')
            ),
            $this->rankedCard($words['acts'][0], 1 === $acts->count() ? 'One act' : $words['acts'][1], $words['acts'][2], $acts, [], null, 'venue' === $mode ? null : 'p'),
            $this->rollCard('New faces', '%s first-timers', $words['firsts'], $firsts, 'b'),
            $this->genresCard($words['genres'], 1 === $this->tagCounts()->count() ? 'One genre' : '%s genres', '%s was on %s of the shows.', $this->tagCounts()),
            'promoter' === $mode ? null : $this->rankedCard($words['promoters'], 1 === $promoters->count() ? 'One promoter' : '%s promoters', '%s put on the most: %s.', $promoters, [], null, 'y'),
            $series->count() < 2 ? null : $this->listCard(
                $words['series'],
                ucfirst($this->word($series->count())).' series',
                sprintf('%s ran %s times this year.', $series->keys()->first(), $this->word((int) $series->first())),
                $series
            ),
            $this->weekCard('When it happens'),
            $this->crowdCard(),
            $followers,
            $this->aheadCard(),
            $this->summaryCard($name, [
                [$this->events->count(), 'shows', 'show'],
                [$nights['count'] ?? 0, 'nights', 'night'],
                ['venue' === $mode ? 0 : $rooms->count(), 'rooms', 'room'],
                [$acts->count(), 'act' === $mode ? 'acts alongside' : 'acts', 'act'],
                ['act' === $mode ? null : $topAct?->name, 'most booked'],
                [$followers['count'] ?? 0, 'new followers', 'new follower'],
                [$firsts->count(), 'first-timers', 'first-timer'],
                [$promoters->count(), 'promoters', 'promoter'],
            ], $words['counted'], $url),
        ];

        return $this->payload(self::VERSION, ['type' => 'entity', 'id' => $id, 'name' => $name, 'url' => $url, 'as' => $mode], $cards);
    }

    /**
     * How many public events the entity has in the year.
     */
    public function count(Entity $entity, int $year): int
    {
        $this->entity = $entity;

        return $this->countIn($year);
    }

    protected function eventQuery(): Builder
    {
        $id = $this->entity->id;

        return Event::query()->where(fn ($events) => $events
            ->where('events.venue_id', $id)
            ->orWhere('events.promoter_id', $id)
            ->orWhereIn('events.id', DB::table('entity_event')->select('event_id')->where('entity_id', $id)));
    }

    /**
     * What the entity mostly was this year: the venue of at least half its
     * events, else their promoter, else an act on their bills.
     */
    private function mode(): string
    {
        $total = $this->events->count();
        $hosted = $this->events->where('venue_id', $this->entity->id)->count();
        $promoted = $this->events->where('promoter_id', $this->entity->id)->count();

        return match (true) {
            $total > 0 && $hosted * 2 >= $total => 'venue',
            $total > 0 && $promoted * 2 >= $total => 'promoter',
            default => 'act',
        };
    }
}
