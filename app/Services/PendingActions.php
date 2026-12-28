<?php

namespace App\Services;

use App\Models\Action;
use App\Models\Activity;
use App\Models\Entity;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Follow;
use App\Models\ResponseType;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * What a signed-out visitor asked to do (follow a page, say they're going to an
 * event), kept through sign in, sign up and email verification and done once
 * they are a verified member (#2578).
 *
 * The guest's click only stores the intent (a GET that changes nothing but the
 * session); the follow or RSVP itself happens on the sign-in POST or on the
 * signed verification link. A new account is unverified when it is created, so
 * its intent waits for the verification link, which may be opened in another
 * browser: it is also kept for a few days under the user's id.
 */
class PendingActions
{
    public const SESSION_KEY = 'pending_action';

    /** how long a guest's click is remembered in their session, in seconds */
    private const SESSION_TTL = 86400;

    /** how long a new account's intent waits for its verification link, in seconds */
    private const PARKED_TTL = 7 * 86400;

    /** action => the kinds of page it applies to */
    private const ACTIONS = [
        'follow' => ['entity', 'series', 'tag'],
        'attend' => ['event'],
    ];

    public function __construct(private readonly FunnelEvents $funnel)
    {
    }

    /**
     * Remember what a guest asked to do. Returns false when the action makes no
     * sense or the page isn't one they can see.
     */
    public function remember(Request $request, string $action, string $type, int $id): bool
    {
        if (!in_array($type, self::ACTIONS[$action] ?? [], true)) {
            return false;
        }

        if (null === ($subject = $this->subject($type, $id, null))) {
            return false;
        }

        $request->session()->put(self::SESSION_KEY, [
            'action' => $action,
            'type' => $type,
            'id' => $id,
            'return' => $this->returnPath($request) ?? $this->pathOf($this->url($type, $subject)),
            'at' => now()->getTimestamp(),
        ]);

        return true;
    }

    /**
     * Remember several artists and venues picked on one page, followed together
     * as a single action (#2580). $return is the path they go back to. Returns
     * false when none of them is a page they can see.
     *
     * @param array<int, int> $ids
     */
    public function rememberFollows(Request $request, array $ids, string $return): bool
    {
        $visible = Entity::whereKey($ids)->orderBy('name')->pluck('id')->all();

        if ([] === $visible) {
            return false;
        }

        $request->session()->put(self::SESSION_KEY, [
            'action' => 'follow',
            'type' => 'entity',
            'id' => array_shift($visible),
            'more' => $visible,
            'return' => $return,
            'at' => now()->getTimestamp(),
        ]);

        return true;
    }

    /**
     * The line for the sign in or sign up page: "Sign in to follow Spirit".
     */
    public function prompt(Request $request, string $verb): ?string
    {
        $pending = $this->fromSession($request);

        if (null === $pending || null === ($subject = $this->subject($pending['type'], $pending['id'], $request->user()))) {
            return null;
        }

        return sprintf('%s to %s', $verb, $this->describe($pending['action'], $subject, count($this->more($pending))));
    }

    /**
     * After sign in, sign up or verification. A verified member's pending action
     * is done and they go back to the page with a toast; an unverified one's is
     * kept for the verification link and they go back to the page to wait for it.
     * Null when nothing was pending, so the caller's normal redirect applies.
     */
    public function complete(Request $request, User $user): ?RedirectResponse
    {
        $pending = $this->fromSession($request) ?? $this->parked($user);

        if (null === $pending) {
            return null;
        }

        // CheckBanned runs before the login POST knows who is signing in
        if ($user->isSuspendedOrBanned()) {
            $this->forget($request, $user);

            return null;
        }

        $subject = $this->subject($pending['type'], $pending['id'], $user);

        if (null === $subject) {
            $this->forget($request, $user);

            return null;
        }

        $return = url($pending['return']);
        $what = $this->describe($pending['action'], $subject, count($this->more($pending)));

        if (!$user->hasVerifiedEmail()) {
            Cache::put($this->parkedKey($user), $pending, self::PARKED_TTL);
            flash()->message('One more step', sprintf('Verify your email and we will %s for you.', $what));

            return redirect()->to($return);
        }

        $more = $this->more($pending);
        foreach ([$subject, ...$more] as $each) {
            $this->perform($request, $pending['action'], $pending['type'], $each, $user);
        }
        $this->forget($request, $user);

        flash()->success('Done', $this->doneMessage($pending['action'], $subject, count($more)));

        return redirect()->to($return);
    }

    /**
     * The same writes as the follow and attend actions of the controllers.
     */
    private function perform(Request $request, string $action, string $type, Model $subject, User $user): void
    {
        if ('attend' === $action) {
            $response = EventResponse::firstOrCreate([
                'event_id' => $subject->getKey(),
                'user_id' => $user->id,
                'response_type_id' => ResponseType::ATTENDING,
            ]);

            if ($response->wasRecentlyCreated) {
                Activity::log($subject, $user, Action::FOLLOW);
                $this->funnel->attend($request);
            }

            return;
        }

        $follow = Follow::firstOrCreate(['object_type' => $type, 'object_id' => $subject->getKey(), 'user_id' => $user->id]);

        if ($follow->wasRecentlyCreated) {
            Activity::log($subject, $user, Action::FOLLOW);
            $this->funnel->follow($request, $type);
        }
    }

    /**
     * The page, if this user (or a guest, for null) may see it.
     */
    private function subject(string $type, int $id, ?User $user): ?Model
    {
        return match ($type) {
            // the Unlisted scope leaves out what this user can't see
            'entity' => Entity::find($id),
            'tag' => Tag::find($id),
            'event' => ($event = Event::find($id)) && $event->isVisibleTo($user) ? $event : null,
            'series' => ($series = Series::find($id)) && $series->isVisibleTo($user) ? $series : null,
            default => null,
        };
    }

    /**
     * The other artists and venues picked with the first (#2580), as far as
     * they still exist.
     *
     * @param array{more?: array<int, int>} $pending
     *
     * @return array<int, Entity>
     */
    private function more(array $pending): array
    {
        $ids = $pending['more'] ?? [];

        return [] === $ids ? [] : Entity::whereKey($ids)->get()->all();
    }

    /**
     * $more is how many other pages the action is for besides $subject.
     */
    private function describe(string $action, Model $subject, int $more = 0): string
    {
        $name = $subject->getAttribute('name').($more > 0 ? ' and '.$more.' more' : '');

        return 'attend' === $action ? sprintf('save %s to your list', $name) : sprintf('follow %s', $name);
    }

    private function doneMessage(string $action, Model $subject, int $more = 0): string
    {
        $name = $subject->getAttribute('name').($more > 0 ? ' and '.$more.' more' : '');

        return 'attend' === $action ? sprintf("You're going to %s", $name) : sprintf("You're following %s", $name);
    }

    private function url(string $type, Model $subject): string
    {
        return route(match ($type) {
            'entity' => 'entities.show',
            'event' => 'events.show',
            'series' => 'series.show',
            default => 'tags.show',
        }, $subject);
    }

    /**
     * Where the click came from, as a path on this site, so a list page (the
     * card star) returns to the list. Anything off-site or an auth page is
     * dropped; the caller falls back to the page itself.
     */
    private function returnPath(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');

        if ('' === $referer || !str_starts_with($referer.'/', rtrim(url('/'), '/').'/')) {
            return null;
        }

        $path = $this->pathOf($referer);

        foreach (['/login', '/register', '/password', '/email/', '/sign-in-to/'] as $auth) {
            if (str_starts_with($path, $auth)) {
                return null;
            }
        }

        return $path;
    }

    private function pathOf(string $url): string
    {
        $parts = parse_url($url);
        $path = '/'.ltrim($parts['path'] ?? '/', '/');

        return isset($parts['query']) ? $path.'?'.$parts['query'] : $path;
    }

    /**
     * @return array{action: string, type: string, id: int, more?: array<int, int>, return: string, at: int}|null
     */
    private function fromSession(Request $request): ?array
    {
        if (!$request->hasSession()) {
            return null;
        }

        $pending = $request->session()->get(self::SESSION_KEY);

        if (!$this->valid($pending) || $pending['at'] < now()->getTimestamp() - self::SESSION_TTL) {
            return null;
        }

        return $pending;
    }

    /**
     * @return array{action: string, type: string, id: int, more?: array<int, int>, return: string, at: int}|null
     */
    private function parked(User $user): ?array
    {
        $pending = Cache::get($this->parkedKey($user));

        return $this->valid($pending) ? $pending : null;
    }

    /**
     * @phpstan-assert-if-true array{action: string, type: string, id: int, more?: array<int, int>, return: string, at: int} $pending
     */
    private function valid(mixed $pending): bool
    {
        return is_array($pending)
            && is_string($pending['action'] ?? null)
            && is_string($pending['type'] ?? null)
            && in_array($pending['type'], self::ACTIONS[$pending['action']] ?? [], true)
            && is_int($pending['id'] ?? null)
            && is_array($pending['more'] ?? [])
            && is_string($pending['return'] ?? null)
            && str_starts_with($pending['return'], '/')
            && !str_starts_with($pending['return'], '//')
            && is_int($pending['at'] ?? null);
    }

    private function forget(Request $request, User $user): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        Cache::forget($this->parkedKey($user));
    }

    private function parkedKey(User $user): string
    {
        return 'pending-action:user:'.$user->id;
    }
}
