<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A tag's Wrapped (#2523): the year of the public events filed under it.
 * Anyone can watch it, so it follows SubjectWrappedBuilder's rules to the
 * letter and names no user.
 */
class TagWrappedBuilder extends SubjectWrappedBuilder
{
    /** Bumped when the payload's shape changes, so stored ones are rebuilt. */
    public const VERSION = 1;

    private Tag $tag;

    /**
     * @return array<string, mixed>
     */
    public function build(Tag $tag, int $year, ?CarbonImmutable $now = null): array
    {
        $this->tag = $tag;
        $this->begin($year, $now);

        $name = (string) $tag->name;
        $bills = $this->bills();
        $venues = $this->venueCounts();
        $promoters = $this->promoterCounts();
        $newVenues = $this->hasHistory() ? $this->newVenues() : [];

        $shows = $this->showsCard('Filed under '.$name);
        $rank = $this->rank();
        if ($rank && $rank <= 20) {
            $shows['lede'] = trim(sprintf('The no. %d tag on the site this year. ', $rank).$shows['lede']);
        }

        $nights = $this->nightsCard('On the calendar', '%s nights');
        $act = $this->actCard('Who carries it', $bills);
        $followers = $this->followersCard('tag', (int) $tag->id);

        $cards = [
            $this->introCard($name.', the year on Arcane City', sprintf('Every show filed under %s.', $name)),
            $shows,
            $this->monthsCard('The season', '%s was the peak', '%2$s shows that month.', $this->eventsByMonth()),
            $nights,
            $this->rankedCard(
                'Where it lives',
                1 === $venues->count() ? 'One room' : '%s rooms',
                count($newVenues) > 0
                    ? ucfirst($this->word(count($newVenues))).' of them new to it this year. %s held the most.'
                    : '%s held the most: %s.',
                $venues,
                $newVenues,
                $this->neighbourhoodFoot('of the shows')
            ),
            $act,
            $this->rollCard('New faces', '%s first-timers', sprintf('On a bill tagged %s for the first time this year.', $name), $this->firstTimers()),
            $this->rankedCard('Who books it', 1 === $promoters->count() ? 'One promoter' : '%s promoters', '%s put on the most: %s.', $promoters, [], null, 'y'),
            $this->genresCard(
                'Travels with',
                '%s other tags',
                sprintf('%%s shared a bill with %s %%s times.', $name),
                $this->tagCounts([(int) $tag->id])
            ),
            $this->weekCard('When it happens'),
            $this->busiestCard('Its biggest night', 'Its biggest nights'),
            $this->crowdCard(),
            $followers,
            $this->aheadCard(),
            $this->summaryCard($name, [
                [$this->events->count(), 'shows', 'show'],
                [$nights['count'] ?? 0, 'nights', 'night'],
                [$venues->count(), 'rooms', 'room'],
                [$bills->count(), 'acts', 'act'],
                [$act['name'] ?? null, 'most billed'],
                [$followers['count'] ?? 0, 'new followers', 'new follower'],
                [$promoters->count(), 'promoters', 'promoter'],
            ], 'public listings tagged '.$name, route('tags.show', ['tag' => $tag->slug])),
        ];

        return $this->payload(self::VERSION, ['type' => 'tag', 'id' => (int) $tag->id, 'name' => $name, 'url' => route('tags.show', ['tag' => $tag->slug])], $cards);
    }

    /**
     * How many public events the tag has in the year.
     */
    public function count(Tag $tag, int $year): int
    {
        $this->tag = $tag;

        return $this->countIn($year);
    }

    protected function eventQuery(): Builder
    {
        return Event::query()->whereIn('events.id', DB::table('event_tag')->select('event_id')->where('tag_id', $this->tag->id));
    }

    /**
     * The venues that held a show under the tag for the first time this year.
     *
     * @return array<int, bool> by entity id
     */
    private function newVenues(): array
    {
        $before = $this->publicEvents()
            ->where('events.start_at', '<', $this->year.'-01-01 00:00:00')
            ->whereIn('events.venue_id', $this->venueCounts()->keys()->all() ?: [0])
            ->distinct()
            ->pluck('events.venue_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        return $this->venueCounts()
            ->keys()
            ->reject(fn (int $id) => $before->has($id))
            ->mapWithKeys(fn (int $id) => [$id => true])
            ->all();
    }

    /**
     * Where the tag stands among all tags by public events starting in the
     * year: 1 is the most used.
     */
    private function rank(): ?int
    {
        $counts = DB::table('event_tag')
            ->join('events', 'events.id', '=', 'event_tag.event_id')
            ->where('events.visibility_id', \App\Models\Visibility::VISIBILITY_PUBLIC)
            ->where('events.start_at', '>=', $this->year.'-01-01 00:00:00')
            ->where('events.start_at', '<', ($this->year + 1).'-01-01 00:00:00')
            ->selectRaw('event_tag.tag_id as tag_id, COUNT(*) as n')
            ->groupBy('event_tag.tag_id')
            ->pluck('n', 'tag_id');
        $mine = (int) ($counts[$this->tag->id] ?? 0);

        return $mine > 0 ? $counts->filter(fn ($n) => (int) $n > $mine)->count() + 1 : null;
    }
}
