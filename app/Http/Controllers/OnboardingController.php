<?php

namespace App\Http\Controllers;

use App\Models\Action;
use App\Models\Activity;
use App\Models\Entity;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Follow;
use App\Models\Profile;
use App\Models\ResponseType;
use App\Models\Tag;
use App\Models\User;
use App\Services\FunnelEvents;
use App\Services\PopularContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Post-signup "Getting To Know You" onboarding (issue #901).
 *
 * Presents popular entities, tags, and events to a freshly-verified user who is
 * not yet following anything, and turns their selections into follows. A picked
 * event is saved as "I'm going" (#2631).
 */
class OnboardingController extends Controller
{
    /**
     * Object types this onboarding flow can create follows for.
     */
    private const FOLLOWABLE_TYPES = ['entity', 'tag'];

    /**
     * The modal pages through each list client-side, up to this many pages.
     */
    private const MAX_PAGES = 10;

    /**
     * Items shown per page in the modal, per section.
     */
    private const ENTITIES_PER_PAGE = 8;

    private const TAGS_PER_PAGE = 12;

    private const EVENTS_PER_PAGE = 6;

    public function __construct(private readonly PopularContent $popular)
    {
        parent::__construct();
    }

    /**
     * Return the popular entities, tags, and events to seed the prompt with.
     */
    public function data(): JsonResponse
    {
        return response()->json([
            'entities' => $this->popularEntities(),
            'tags' => $this->popularTags(),
            'events' => $this->popularEvents(),
        ]);
    }

    /**
     * Follow the selected artists, venues and tags, mark the member as going to
     * the selected events, and mark onboarding complete.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'entities' => ['array'],
            'entities.*' => ['integer'],
            'tags' => ['array'],
            'tags.*' => ['integer'],
            'events' => ['array'],
            'events.*' => ['integer'],
        ]);

        $followed = 0;
        $followed += $this->followSelected($user, 'entity', Entity::class, $validated['entities'] ?? []);
        $followed += $this->followSelected($user, 'tag', Tag::class, $validated['tags'] ?? []);
        $attending = $this->attendSelected($user, $validated['events'] ?? []);

        $this->markOnboarding($user, 'onboarding_completed_at');

        return response()->json([
            'success' => true,
            'followed' => $followed,
            'attending' => $attending,
        ]);
    }

    /**
     * Dismiss the onboarding prompt. The first time it is offered once more
     * later on; dismissing that second offer is final (#2602).
     */
    public function dismiss(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isDueSecondFollowOffer()) {
            $this->markOnboarding($user, 'follow_offer_closed_at');
        } elseif (! $user->profile?->onboarding_dismissed_at) {
            // the first date stands: a second tab or a reopened picker doesn't move the next offer
            $this->markOnboarding($user, 'onboarding_dismissed_at');
        }

        return response()->json(['success' => true]);
    }

    /**
     * Follow what was ticked on the card of an event the member just added (#2602).
     */
    public function followFromEvent(Request $request, Event $event): RedirectResponse
    {
        abort_unless((int) $event->created_by === $request->user()->id, 404);

        $validated = $request->validate([
            'entities' => ['array'],
            'entities.*' => ['integer'],
            'tags' => ['array'],
            'tags.*' => ['integer'],
        ]);

        if (empty($validated['entities']) && empty($validated['tags'])) {
            flash()->error('Nothing ticked', 'Tick at least one thing to follow.');

            return redirect()->route('events.show', compact('event'));
        }

        $user = $request->user();
        $followed = $this->followSelected($user, 'entity', Entity::class, $validated['entities'] ?? [])
            + $this->followSelected($user, 'tag', Tag::class, $validated['tags'] ?? []);

        $this->markOnboarding($user, 'follow_offer_closed_at');

        flash()->success('Following', sprintf("You're following %d new %s.", $followed, $followed === 1 ? 'page' : 'pages'));

        return redirect()->route('events.show', compact('event'));
    }

    /**
     * "No thanks" on that card: the last offer, so neither it nor the picker comes back.
     */
    public function closeEventOffer(Request $request, Event $event): RedirectResponse
    {
        abort_unless((int) $event->created_by === $request->user()->id, 404);

        $this->markOnboarding($request->user(), 'follow_offer_closed_at');

        return redirect()->route('events.show', compact('event'));
    }

    /**
     * Create idempotent follow rows for a set of selected object ids.
     *
     * @param array<int, int> $ids
     */
    private function followSelected(User $user, string $type, string $modelClass, array $ids): int
    {
        if (! in_array($type, self::FOLLOWABLE_TYPES, true) || empty($ids)) {
            return 0;
        }

        // Only follow objects that actually exist.
        $existingIds = $modelClass::query()->whereIn('id', $ids)->pluck('id');

        // Skip anything the user already follows so the action is idempotent.
        $alreadyFollowing = Follow::query()
            ->where('user_id', $user->id)
            ->where('object_type', $type)
            ->whereIn('object_id', $existingIds)
            ->pluck('object_id')
            ->all();

        $count = 0;

        foreach ($existingIds as $id) {
            if (in_array($id, $alreadyFollowing, true)) {
                continue;
            }

            Follow::firstOrCreate(['object_type' => $type, 'object_id' => $id, 'user_id' => $user->id]);

            $object = $modelClass::find($id);
            if ($object) {
                Activity::log($object, $user, Action::FOLLOW);
            }

            $count++;
        }

        app(FunnelEvents::class)->follow(request(), $type, $count);

        return $count;
    }

    /**
     * Mark the member as going to the selected events, the same writes as the
     * "I'm going" button: an event follow is read by nothing, so a pick saved
     * as one never showed up anywhere (#2631).
     *
     * @param array<int, int> $ids
     */
    private function attendSelected(User $user, array $ids): int
    {
        if (empty($ids)) {
            return 0;
        }

        $count = 0;

        foreach (Event::query()->visible($user)->whereKey($ids)->get() as $event) {
            $response = EventResponse::firstOrCreate([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'response_type_id' => ResponseType::ATTENDING,
            ]);

            if ($response->wasRecentlyCreated) {
                Activity::log($event, $user, Action::FOLLOW);
                app(FunnelEvents::class)->attend(request());
                $count++;
            }
        }

        return $count;
    }

    /**
     * Stamp the given onboarding column on the user's profile (creating the
     * profile row if the user does not have one yet).
     */
    private function markOnboarding(User $user, string $column): void
    {
        $profile = $user->profile;

        if (! $profile) {
            $profile = new Profile(['user_id' => $user->id]);
            $profile->user_id = $user->id;
        }

        $profile->{$column} = now();
        $profile->save();
    }

    /**
     * Popular entities = follows + upcoming events, highest first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function popularEntities(): array
    {
        $entities = $this->popular->entities(self::ENTITIES_PER_PAGE * self::MAX_PAGES);

        return $entities->map(fn (Entity $entity) => [
            'id' => $entity->id,
            'name' => $entity->name,
            'subtitle' => $entity->entityType?->name,
            'image' => $entity->getPrimaryPhotoThumbnailPath(),
        ])->all();
    }

    /**
     * Popular tags = events + follows, highest first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function popularTags(): array
    {
        $tags = $this->popular->tags(self::TAGS_PER_PAGE * self::MAX_PAGES);

        return $tags->map(fn (Tag $tag) => [
            'id' => $tag->id,
            'name' => $tag->name,
        ])->all();
    }

    /**
     * Popular events = upcoming, public, most attendees first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function popularEvents(): array
    {
        $events = $this->popular->events(auth()->user(), self::EVENTS_PER_PAGE * self::MAX_PAGES);

        return $events->map(fn (Event $event) => [
            'id' => $event->id,
            'name' => $event->name,
            'subtitle' => trim(collect([
                $event->start_at?->format('M j'),
                $event->venueLabel(),
            ])->filter()->implode(' · ')) ?: null,
        ])->all();
    }
}
