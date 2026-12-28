<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Event;
use App\Models\Follow;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The follow card on an event its creator has just added (#2602): its venue,
 * artists and tags, to follow in one go. Many members sign up to add an event,
 * dismiss the "pick what to follow" step and end up following nothing.
 *
 * It shows for a day on a member's first event, or on any new one while they
 * follow nothing, until they answer it (Profile::follow_offer_closed_at).
 */
class FollowOffer
{
    /** how long after an event is added its page carries the card, in hours */
    private const OFFER_HOURS = 24;

    /**
     * What this member could follow from the event, or null when there is no offer.
     *
     * @return array{entities: Collection<int, Entity>, tags: Collection<int, Tag>}|null
     */
    public function forEvent(Event $event, ?User $user): ?array
    {
        if ($user === null
            || (int) $event->created_by !== $user->id
            || $event->created_at === null
            || $event->created_at->lt(now()->subHours(self::OFFER_HOURS))
            || $user->profile?->follow_offer_closed_at !== null
            || ! $user->hasVerifiedEmail()
        ) {
            return null;
        }

        /** @var Collection<string, array<int, int>> $following */
        $following = Follow::query()
            ->where('user_id', $user->id)
            ->get(['object_type', 'object_id'])
            ->groupBy('object_type')
            ->map(fn ($follows) => $follows->pluck('object_id')->all());

        $isFirstEvent = ! Event::query()->where('created_by', $user->id)->whereKeyNot($event->id)->exists();

        if ($following->isNotEmpty() && ! $isFirstEvent) {
            return null;
        }

        // the venue first; it and the promoter are among the related entities
        $entities = $event->entities
            ->whereNotIn('id', $following->get('entity', []))
            ->sortBy(fn (Entity $entity) => $entity->id === $event->venue_id ? 0 : 1)
            ->values();
        $tags = $event->tags->whereNotIn('id', $following->get('tag', []))->values();

        return $entities->isEmpty() && $tags->isEmpty() ? null : compact('entities', 'tags');
    }
}
