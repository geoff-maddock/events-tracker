<?php

namespace App\Http\Middleware;

use App\Models\Entity;
use App\Services\EntityStats;
use App\Services\GuestPageCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a kept copy of a public page to a request with no session (#1862):
 * most crawlers, and people arriving from a search result or a shared link.
 * Such a page depends on nothing but its address, so one copy fits them all.
 *
 * It runs last in the web group, after the new session has started. What a
 * page does besides its HTML is kept with it and repeated for each visitor:
 * their own CSRF token, the session values the page sets (where to return to
 * after signing in), and the entity page view.
 *
 * The X-Guest-Cache response header says "hit" or "miss"; without it the
 * request wasn't one this applies to.
 */
class CacheGuestPages
{
    private const TOKEN_PLACEHOLDER = '%%guest-page-csrf-token%%';

    /** Tracking parameters on shared links; the page is the same without them. */
    private const TRACKING_PARAMETERS = '/^(utm_[a-z_]+|fbclid|gclid|igshid|igsh|mc_cid|mc_eid)$/';

    /** Session keys that belong to the visit, not to the page. */
    private const VISIT_KEYS = ['_token', '_flash', '_previous', 'tracked_url', 'previous_url'];

    public function __construct(
        private readonly GuestPageCache $pages,
        private readonly EntityStats $stats,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->applies($request)) {
            return $next($request);
        }

        $address = $this->address($request);
        $page = $this->pages->get($address);

        if (null !== $page) {
            return $this->serve($request, $page);
        }

        // read before the page is built, so an edit during the build makes the copy out of date
        $version = $this->pages->version();
        // the Back button falls back to the referring page, which is one visitor's own
        $request->headers->remove('referer');

        $response = $next($request);

        if ($this->canKeep($request, $response)) {
            $token = $request->session()->token();
            $this->pages->put($address, [
                'version' => $version,
                'body' => (string) gzencode(str_replace($token, self::TOKEN_PLACEHOLDER, (string) $response->getContent()), 6),
                'session' => collect($request->session()->all())->except(self::VISIT_KEYS)->all(),
                'entity' => $request->attributes->get(EntityStats::VIEWED_ENTITY),
            ]);
        }

        $response->headers->set('X-Guest-Cache', 'miss');

        return $response;
    }

    private function applies(Request $request): bool
    {
        if (!GuestPageCache::enabled()
            || !$request->isMethod('GET')
            || $request->ajax()
            || $request->expectsJson()
            || !$request->routeIs(...config('guest_cache.routes'))
            || !$request->hasSession()
            || null !== $request->user()) {
            return false;
        }

        // any cookie but Google Analytics' own may be a session, a "remember me" or a choice the page respects
        foreach ($request->cookies->keys() as $name) {
            if (!preg_match('/^_g(a|id|at|cl)/', (string) $name)) {
                return false;
            }
        }

        foreach ($request->query->all() as $name => $value) {
            if ($name === 'page') {
                if (!is_string($value) || !ctype_digit($value) || (int) $value < 1 || (int) $value > config('guest_cache.max_page')) {
                    return false;
                }
            } elseif (!preg_match(self::TRACKING_PARAMETERS, (string) $name)) {
                return false;
            }
        }

        return true;
    }

    private function address(Request $request): string
    {
        return $request->getSchemeAndHttpHost().'/'.ltrim($request->path(), '/').'?page='.(int) $request->query('page', '1');
    }

    /**
     * @param array{version: string, body: string, session: array<string, mixed>, entity: int|null} $page
     */
    private function serve(Request $request, array $page): Response
    {
        $session = $request->session();
        $session->put($page['session']);

        if (null !== $page['entity'] && $entity = Entity::find($page['entity'])) {
            $this->stats->recordView($entity, $request, null);
        }

        return response(str_replace(self::TOKEN_PLACEHOLDER, $session->token(), (string) gzdecode($page['body'])))
            ->header('X-Guest-Cache', 'hit');
    }

    private function canKeep(Request $request, Response $response): bool
    {
        $session = $request->session();

        return 200 === $response->getStatusCode()
            && is_string($response->getContent())
            && str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')
            // a copy built with tracking parameters could carry them in its links
            && [] === array_diff(array_keys($request->query->all()), ['page'])
            // a message meant for this visitor
            && [] === $session->get('_flash.new', [])
            && [] === $session->get('_flash.old', [])
            && null === $request->user();
    }
}
