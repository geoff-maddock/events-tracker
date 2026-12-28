<?php

namespace App\Services\Integrations\Discord;

use App\Models\DiscordTarget;
use App\Models\Event;
use App\Models\EventShowing;
use App\Models\Tag;
use App\Services\EventTime;
use App\Services\Utm;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns events into Discord webhook payloads (issue #2058).
 *
 * Two rules govern everything here:
 *
 *  1. Never emit a field with an empty value. Discord answers one with an
 *     opaque 400 that says nothing about which field was at fault, so an
 *     event missing a venue or a ticket link must omit those fields entirely
 *     rather than send a blank string.
 *  2. Clamp every string against config('discord.limits'). Over-long content
 *     is rejected the same opaque way.
 *
 * Every absolute instant comes from App\Services\EventTime, never from the
 * model's cast Carbon. Discord resolves <t:unix> tags against the viewer's own
 * clock, so an instant computed in the app's fixed-offset 'Etc/GMT+5' zone shows an
 * hour late for the eight months of the year the timezone actually observes.
 *
 * Note this does not reuse InstagramCaption::forEvent(): that is shaped for
 * its platform — hashtags, @handles — none of which belong in a Discord embed.
 */
class DiscordEmbedBuilder
{
    /**
     * Shorter summary used when a full-detail roundup overruns the description
     * budget. See digestDescription().
     */
    private const DIGEST_SUMMARY_FALLBACK = 60;

    // digest headlines, longest first
    private const HEADLINE_FULL = 0;

    private const HEADLINE_COMPACT = 1;

    private const HEADLINE_MINIMAL = 2;

    /** A short run's dates listed in one announcement (#2375). */
    private const SHOWINGS_LISTED = 10;

    /** A short run's dates on one roundup line. */
    private const DIGEST_DATES_LISTED = 3;

    /**
     * A single-event announcement, reminder, or manual post. $campaign names it in
     * the links, for Google Analytics (#2579).
     *
     * @return array<string, mixed>
     */
    public function forEvent(Event $event, DiscordTarget $target, string $campaign = Utm::AUTOPOST): array
    {
        return $this->wrap($target, [$this->eventEmbed($event, $target, $campaign)]);
    }

    /**
     * A weekly roundup. Rendered as one embed with a markdown list rather than
     * one embed per event: Discord caps a message at 10 embeds and 6000 total
     * characters, and a wall of flyers is unreadable in a busy channel.
     *
     * @param  Collection<int, Event>  $events
     * @return array<string, mixed>
     */
    public function forDigest(
        DiscordTarget $target,
        Collection $events,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $embed = [
            'title' => $this->clamp(
                'Upcoming events · '.$from->format('M j').'–'.$to->format('M j'),
                'title'
            ),
            'description' => $this->digestDescription($events, (int) $this->limit('description'), $from, $to),
            'color' => $this->color($target),
            'footer' => ['text' => $this->clamp(config('app.app_name').' · '.rtrim((string) config('app.url'), '/'), 'footer')],
        ];

        return $this->wrap($target, [$embed]);
    }

    /**
     * A connection test, so an admin can confirm a webhook works before any
     * real event depends on it.
     *
     * @return array<string, mixed>
     */
    public function forTest(DiscordTarget $target): array
    {
        return $this->wrap($target, [[
            'title' => $this->clamp('Test message from '.config('app.app_name'), 'title'),
            'description' => $this->clamp(
                'If you can read this, the webhook for **'.$target->name.'** is working. '
                .'Events matching this channel\'s filters will appear here.',
                'description'
            ),
            'color' => $this->color($target),
        ]], includeMention: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function eventEmbed(Event $event, DiscordTarget $target, string $campaign): array
    {
        $embed = [
            'title' => $this->clamp($event->name, 'title'),
            'url' => Utm::discord(route('events.show', $event), $campaign),
            'color' => $this->color($target),
            'fields' => $this->fields($event, $campaign),
        ];

        // route() takes the model, not ->id: Event::getRouteKeyName() is 'slug',
        // so this yields the canonical /events/{slug} URL.

        if (null !== ($description = $this->description($event))) {
            $embed['description'] = $description;
        }

        if (null !== ($image = $event->getPrimaryPhotoPath())) {
            $embed['image'] = ['url' => $image];
        }

        if (null !== ($startsAt = EventTime::toInstant($this->next($event)?->start_at))) {
            $embed['timestamp'] = $startsAt->toIso8601String();
        }

        if (null !== $event->eventType) {
            $embed['author'] = ['name' => $this->clamp($event->eventType->name, 'title')];
        }

        if (null !== ($footer = $this->footer($event))) {
            $embed['footer'] = ['text' => $footer];
        }

        return $embed;
    }

    /**
     * Only fields with real content. Every entry here is conditional for the
     * reason in the class docblock.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fields(Event $event, string $campaign): array
    {
        $fields = [];
        // a short run's next date; its other dates follow under Showings (#2375)
        $next = $this->next($event);

        if (null !== ($startsAt = EventTime::toInstant($next?->start_at))) {
            // Discord renders <t:unix:F> in each viewer's own timezone, which
            // beats baking one timezone's string into the message.
            $when = '<t:'.$startsAt->timestamp.':F>';

            if (null !== ($doorsAt = EventTime::toInstant($next?->door_at))) {
                $when .= "\nDoors <t:".$doorsAt->timestamp.':t>';
            }

            $fields[] = $this->field('When', $when);
        }

        if (null !== ($showings = $this->showings($event))) {
            $fields[] = $this->field('Showings', $showings);
        }

        // a public channel: an unlisted venue is named but never linked, whoever queued the post
        if (null !== ($venue = $event->publicVenue())) {
            $fields[] = $this->field('Where', '['.$venue->name.']('.Utm::discord(route('entities.show', $venue), $campaign).')', inline: true);
        } elseif (null !== $event->venueLabel()) {
            $fields[] = $this->field('Where', $this->escapeMarkdown($event->venueLabel()), inline: true);
        }

        if (null !== ($price = $this->price($event))) {
            $fields[] = $this->field('Price', $price, inline: true);
        }

        if ('' !== $event->age_format) {
            $fields[] = $this->field('Ages', $event->age_format, inline: true);
        }

        if (! empty($event->ticket_link)) {
            $fields[] = $this->field('Tickets', '['.Str::limit($event->ticket_link, 60).']('.$event->ticket_link.')');
        }

        return array_slice(array_filter($fields), 0, (int) $this->limit('fields'));
    }

    /**
     * The date a post leads with: a short run's next showing, otherwise
     * start_at (also once a run is over).
     */
    private function next(Event $event): ?EventShowing
    {
        if ($event->isMultiDate() && null !== ($next = $event->nextOccurrence())) {
            return $next;
        }

        return $event->occurrences()->first();
    }

    /**
     * Every date a short run has left, one per line. Null for a single-date
     * event and for a run down to its last date, which When already shows.
     */
    private function showings(Event $event): ?string
    {
        return $event->showtimesSummary(
            self::SHOWINGS_LISTED,
            fn (EventShowing $showing): string => '<t:'.EventTime::toInstant($showing->start_at)?->timestamp.':f>',
            "\n",
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function field(string $name, ?string $value, bool $inline = false): ?array
    {
        $value = $this->clamp($value, 'field_value');

        if (null === $value) {
            return null;
        }

        return [
            'name' => $this->clamp($name, 'field_name'),
            'value' => $value,
            'inline' => $inline,
        ];
    }

    private function description(Event $event): ?string
    {
        $short = trim((string) $event->short);

        if ('' === $short) {
            $short = trim(Str::limit(strip_tags((string) $event->description), 300));
        }

        return $this->clamp($short, 'description');
    }

    /**
     * Null omits the field (no price was entered); a price of 0 is "Free" (#2261).
     */
    private function price(Event $event): ?string
    {
        $presale = $event->presalePriceLabel();
        $door = $event->doorPriceLabel();

        if (null !== $presale && null !== $door) {
            return 'Free' === $presale && 'Free' === $door ? 'Free' : $presale.' presale / '.$door.' door';
        }

        return $presale ?? $door;
    }

    private function footer(Event $event): ?string
    {
        $tags = $event->tags->pluck('name')->filter()->implode(' · ');

        return $this->clamp($tags, 'footer');
    }

    /**
     * The roundup body, at the richest detail level that fits.
     *
     * An entry with a summary and four linked tags costs roughly 450
     * characters, so a full week of events can overrun the 4096 available. A
     * roundup's job is to list the week: losing events off the end is worse
     * than losing a few words of summary, so an overflow shortens every entry
     * before it drops any.
     *
     * @param  Collection<int, Event>  $events
     */
    private function digestDescription(Collection $events, int $limit, CarbonInterface $from, CarbonInterface $to): string
    {
        $summary = (int) config('discord.digest.summary_length', 140);
        $tags = (int) config('discord.digest.tag_limit', 4);
        $entries = [];

        // [summary length, tag count, headline], richest first; 0 drops that part
        // of the subtext. Then the bare headline the digest used before the
        // subtext existed, and then compact headlines: long event names (which
        // repeat in the slug URL) made even bare headlines overrun the limit and
        // drop the end of the week, so shorten the name and link by id first.
        $levels = [
            [$summary, $tags, self::HEADLINE_FULL],
            [min(self::DIGEST_SUMMARY_FALLBACK, $summary), $tags, self::HEADLINE_FULL],
            [0, $tags, self::HEADLINE_FULL],
            [0, (int) min(2, $tags), self::HEADLINE_FULL],
            [0, 0, self::HEADLINE_FULL],
            [0, 0, self::HEADLINE_COMPACT],
            [0, 0, self::HEADLINE_MINIMAL],
        ];

        // the campaign tags readers never see give way before anything they do (#2579)
        $links = [
            fn (string $url): string => Utm::discord($url, Utm::DIGEST),
            Utm::discordSource(...),
            fn (string $url): string => $url,
        ];

        foreach ($levels as [$summaryLength, $tagLimit, $headline]) {
            foreach ($links as $link) {
                $entries = $events->map(
                    fn (Event $event): string => $this->digestEntry($event, $link, $summaryLength, $tagLimit, $headline, $from, $to)
                )->all();

                $joined = implode("\n\n", $entries);

                if (mb_strlen($joined) <= $limit) {
                    return $joined;
                }
            }
        }

        // More events than fit even bare: drop the tail on a whole-entry
        // boundary, so nothing ends mid markdown-link.
        return $this->joinWithinLimit($entries, $limit);
    }

    /**
     * One digest entry: a headline, and — when the event has either — a second
     * line carrying its summary and up to $tagLimit linked tags.
     *
     * The second line is Discord subtext ('-# '), which renders small and grey.
     * That keeps a 25-event roundup scannable: the headlines still read as a
     * list, with the detail underneath rather than competing with them.
     *
     * @param  \Closure(string): string  $link  adds the campaign tags to a link
     */
    private function digestEntry(
        Event $event,
        \Closure $link,
        int $summaryLength,
        int $tagLimit,
        int $headline = self::HEADLINE_FULL,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
    ): string {
        $line = $headline === self::HEADLINE_FULL
            ? '**['.$this->escapeMarkdown($event->name).']('.$link(route('events.show', $event)).')**'
            // shorter link text, and the id URL (/events/123) instead of the name-length slug
            : '**['.$this->escapeMarkdown(Str::limit((string) $event->name, $headline === self::HEADLINE_COMPACT ? 60 : 40, '…')).']('.$link(route('events.show', $event->id)).')**';

        if (null !== ($dates = $this->digestDates($event, $from, $to))) {
            $line .= ' — '.$dates;
        }

        if ($headline !== self::HEADLINE_MINIMAL && null !== $event->venueLabel()) {
            $line .= ' · '.$this->escapeMarkdown($event->venueLabel());
        }

        if ($headline === self::HEADLINE_FULL && null !== ($price = $this->price($event))) {
            $line .= ' · '.$price;
        }

        $detail = array_merge(
            array_filter([$this->digestSummary($event, $summaryLength)]),
            $this->digestTags($event, $tagLimit, $link),
        );

        if ([] !== $detail) {
            $line .= "\n-# ".implode(' · ', $detail);
        }

        return $line;
    }

    /**
     * The roundup's date for an event: each date a short run plays inside the
     * window, so one entry covers the run (#2375), else start_at.
     */
    private function digestDates(Event $event, ?CarbonInterface $from, ?CarbonInterface $to): ?string
    {
        $dates = $event->isMultiDate() && null !== $from && null !== $to
            ? $event->occurrencesBetween($from, $to)
            : collect();

        if ($dates->isEmpty()) {
            $dates = $event->occurrences()->take(1);
        }

        if ($dates->isEmpty()) {
            return null;
        }

        $line = $dates->take(self::DIGEST_DATES_LISTED)
            ->map(fn (EventShowing $showing): string => '<t:'.EventTime::toInstant($showing->start_at)?->timestamp.':D>')
            ->implode(', ');

        if ($dates->count() > self::DIGEST_DATES_LISTED) {
            $line .= ' + '.($dates->count() - self::DIGEST_DATES_LISTED).' more';
        }

        return $line;
    }

    /**
     * The event's summary, flattened to a single line.
     *
     * Whitespace is collapsed because a newline would terminate the subtext
     * block, dropping the tags out of it and leaving a stray line in the
     * middle of the roundup.
     */
    private function digestSummary(Event $event, int $length): ?string
    {
        if ($length <= 0) {
            return null;
        }

        $summary = trim((string) $event->short);

        if ('' === $summary) {
            $summary = trim(strip_tags((string) $event->description));
        }

        $summary = trim((string) preg_replace('/\s+/u', ' ', $summary));

        if ('' === $summary) {
            return null;
        }

        return $this->escapeMarkdown(Str::limit($summary, $length, '…'));
    }

    /**
     * Tags as links to their own pages, capped — a busy event can carry a
     * dozen, which would swamp the summary it sits beside.
     *
     * @param  \Closure(string): string  $link
     * @return array<int, string>
     */
    private function digestTags(Event $event, int $limit, \Closure $link): array
    {
        if ($limit <= 0) {
            return [];
        }

        return $event->tags
            ->filter(fn (Tag $tag): bool => '' !== trim((string) $tag->name))
            ->take($limit)
            ->map(fn (Tag $tag): string => '['.$this->escapeMarkdown($tag->name).']('.$link(route('tags.show', $tag)).')')
            ->values()
            ->all();
    }

    /**
     * Assemble the message around its embeds.
     *
     * @param  array<int, array<string, mixed>>  $embeds
     * @return array<string, mixed>
     */
    private function wrap(DiscordTarget $target, array $embeds, bool $includeMention = true): array
    {
        $payload = ['embeds' => array_slice($embeds, 0, (int) $this->limit('embeds'))];

        if ($includeMention && ! empty($target->mention)) {
            $payload['content'] = $target->mention;
        }

        if (null !== ($username = $target->username ?? config('discord.username'))) {
            $payload['username'] = Str::limit((string) $username, 80, '');
        }

        if (null !== ($avatar = $target->avatar_url ?? config('discord.avatar_url'))) {
            $payload['avatar_url'] = (string) $avatar;
        }

        return $payload;
    }

    /**
     * Join entries while staying under a character budget, rather than
     * truncating mid-entry and leaving a broken markdown link. Entries are
     * separated by a blank line, since an entry is itself two lines.
     *
     * @param  array<int, string>  $entries
     */
    private function joinWithinLimit(array $entries, int $limit): string
    {
        $out = '';

        foreach ($entries as $line) {
            $candidate = ('' === $out) ? $line : $out."\n\n".$line;

            if (mb_strlen($candidate) > $limit) {
                break;
            }

            $out = $candidate;
        }

        return $out;
    }

    private function color(DiscordTarget $target): int
    {
        return (int) ($target->embed_color ?? config('discord.embed_color', 0x7B2FF7));
    }

    /**
     * Trim and cap a string, returning null when nothing is left — the caller
     * then omits the key entirely.
     */
    private function clamp(?string $value, string $limitKey): ?string
    {
        $value = trim((string) $value);

        if ('' === $value) {
            return null;
        }

        $limit = (int) $this->limit($limitKey);

        return mb_strlen($value) > $limit ? mb_substr($value, 0, $limit - 1).'…' : $value;
    }

    private function limit(string $key): int
    {
        return (int) config('discord.limits.'.$key, 1024);
    }

    /**
     * Keep an event name containing *, _, ~ or ` from reformatting the line.
     */
    private function escapeMarkdown(string $value): string
    {
        return preg_replace('/([*_~`|\\\\])/', '\\\\$1', $value) ?? $value;
    }
}
