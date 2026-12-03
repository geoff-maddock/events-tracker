<?php

namespace App\Services;

use App\Models\Action;
use App\Models\Event;
use App\Models\Visibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The whole site's Wrapped (#2525): the year of every public event, for
 * anyone to watch. See SubjectWrappedBuilder for what may be in it.
 *
 * The people who keep the listings up are thanked as a number: naming them
 * would need their say-so.
 */
class SiteWrappedBuilder extends SubjectWrappedBuilder
{
    /** Bumped when the payload's shape changes, so stored ones are rebuilt. */
    public const VERSION = 1;

    /**
     * @return array<string, mixed>
     */
    public function build(int $year, ?CarbonImmutable $now = null): array
    {
        $this->begin($year, $now);

        $name = (string) config('app.app_name');
        $url = url('/');
        $bills = $this->bills();
        $rooms = $this->venueCounts();
        $newRooms = $this->newVenues();
        $tags = $this->tagCounts();
        $rising = $this->rising($tags);

        $nights = $this->nightsCard('Every night', '%s nights', ['Something on', 'Two or more', 'The longest run']);
        $act = $this->actCard('On the most bills', $bills);
        $built = $this->builtCard();

        $cards = [
            $this->introCard($name.', the year in shows', 'Every show on the list.'),
            $this->showsCard('On the list', 'The first year on the list.'),
            $nights,
            $this->busiestCard('The busiest night', 'The busiest nights'),
            $this->rankedCard('The rooms', '%s rooms', '%s held the most: %s.', $rooms, $newRooms, $this->neighbourhoodFoot('of the shows')),
            $this->rollCard('New rooms', '%s new rooms', 'Their first show on the list was this year.', $rooms->intersectByKeys($newRooms), 'b'),
            $act,
            $this->genresCard('The sound', '%s genres', '%s was on %s of the shows.', $tags),
            $rising->isEmpty() ? null : $this->listCard('Rising', 'On the way up', sprintf('More %s than last year, and it wasn\'t the only one.', $rising->keys()->first()), $rising, 'y'),
            $this->monthsCard('The season', '%s was the peak', '%2$s shows that month.', $this->eventsByMonth(), null, 'p'),
            $this->weekCard('The week'),
            $this->crowdCard(),
            $built,
            $this->aheadCard('Still to come', 'Not done yet'),
            $this->summaryCard($name, [
                [$this->events->count(), 'shows', 'show'],
                [$nights['count'] ?? 0, 'nights', 'night'],
                [$rooms->count(), 'rooms', 'room'],
                [$bills->count(), 'acts', 'act'],
                [$tags->count(), 'genres', 'genre'],
                [$built['people'] ?? 0, 'people kept it up', 'person kept it up'],
            ], 'public listings', $url),
        ];

        return $this->payload(self::VERSION, ['type' => 'site', 'id' => 0, 'name' => $name, 'url' => $url], $cards);
    }

    /**
     * How many public events the site has in the year.
     */
    public function count(int $year): int
    {
        return $this->countIn($year);
    }

    protected function eventQuery(): Builder
    {
        return Event::query();
    }

    /**
     * The tags that grew the most against last year, among those with a
     * footing in both: name => "+12".
     *
     * @param Collection<string, int> $tags this year's
     *
     * @return Collection<string, non-falsy-string>
     */
    private function rising(Collection $tags): Collection
    {
        $last = DB::table('event_tag')
            ->join('tags', 'tags.id', '=', 'event_tag.tag_id')
            ->join('events', 'events.id', '=', 'event_tag.event_id')
            ->where('events.visibility_id', Visibility::VISIBILITY_PUBLIC)
            ->where('events.start_at', '>=', ($this->year - 1).'-01-01 00:00:00')
            ->where('events.start_at', '<', $this->year.'-01-01 00:00:00')
            ->selectRaw('tags.name as name, COUNT(DISTINCT event_tag.event_id) as n')
            ->groupBy('tags.name')
            ->pluck('n', 'name');

        return $tags
            ->filter(fn (int $n, string $name) => (int) ($last[$name] ?? 0) >= 5 && $n > (int) $last[$name])
            ->map(fn (int $n, string $name) => $n - (int) $last[$name])
            ->sortDesc()
            ->take(6)
            ->map(fn (int $gain) => '+'.number_format($gain));
    }

    /**
     * What it took to keep the list up this year, from the activity log: how
     * many people added or changed a listing, and how much was added.
     *
     * @return array<string, mixed>|null
     */
    private function builtCard(): ?array
    {
        $activity = fn () => DB::table('activities')
            ->where('created_at', '>=', $this->year.'-01-01 00:00:00')
            ->where('created_at', '<', ($this->year + 1).'-01-01 00:00:00');

        $people = (int) $activity()
            ->whereIn('action_id', [Action::CREATE, Action::UPDATE])
            ->whereIn('object_table', ['Event', 'Entity', 'Series'])
            ->whereNotNull('user_id')
            ->distinct()
            ->count('user_id');
        if ($people < 1) {
            return null;
        }

        $created = $activity()
            ->where('action_id', Action::CREATE)
            ->whereIn('object_table', ['Event', 'Entity', 'Series'])
            ->selectRaw('object_table, COUNT(*) as n')
            ->groupBy('object_table')
            ->pluck('n', 'object_table');

        $stats = array_values(array_filter([
            [$people, 1 === $people ? 'person added or fixed a listing' : 'people added or fixed a listing'],
            [(int) ($created['Event'] ?? 0), 'listings added'],
            [(int) ($created['Entity'] ?? 0), 'artists, venues and crews added'],
            [(int) ($created['Series'] ?? 0), 'series started'],
        ], fn (array $stat) => $stat[0] > 0));

        return [
            'type' => 'built',
            'tone' => 'w',
            'label' => 'Built by',
            'title' => 'Kept up by hand',
            'lede' => 'The list is kept up by the people who use it. This is what went into it this year.',
            'stats' => $stats,
            'people' => $people,
            'flyers' => array_slice($this->flyers(18), 0, 18),
        ];
    }
}
