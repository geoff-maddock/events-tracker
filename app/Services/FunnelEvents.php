<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;

/**
 * What a visitor has just done, for Google Analytics: signed up, verified their
 * email, signed in, followed, said they're going, added an event (#2579).
 *
 * Recorded on the server once it has happened, so a failed form or a click that
 * did nothing isn't counted, and sent by the browser. Events wait in the session
 * for the next page (partials/funnel-events). A script that says it can send them
 * itself gets them with its answer instead (SendFunnelEvents).
 *
 * Never put anything about the person in the parameters.
 */
class FunnelEvents
{
    /** Sent by a script that reads this header from the answer, and the header itself. */
    public const HEADER = 'X-Funnel-Events';

    private const SESSION_KEY = 'funnel_events';

    public static function enabled(): bool
    {
        return (string) config('app.analytics') !== '';
    }

    public function signUp(Request $request, string $method = 'password'): void
    {
        $this->record($request, 'sign_up', ['method' => $method]);
    }

    public function verify(Request $request): void
    {
        $this->record($request, 'verify');
    }

    public function login(Request $request, string $method = 'password'): void
    {
        $this->record($request, 'login', ['method' => $method]);
    }

    /** One event however many were followed at once, so a long list stays one line in the header. */
    public function follow(Request $request, string $objectType, int $count = 1): void
    {
        if ($count > 0) {
            $this->record($request, 'follow', ['object_type' => $objectType, 'count' => $count]);
        }
    }

    public function attend(Request $request): void
    {
        $this->record($request, 'attend');
    }

    public function eventCreate(Request $request): void
    {
        $this->record($request, 'event_create');
    }

    /**
     * The events not sent yet, which are then forgotten.
     *
     * @return list<array{name: string, params: array<string, int|string>}>
     */
    public function pull(Request $request): array
    {
        return $request->hasSession() ? $request->session()->pull(self::SESSION_KEY, []) : [];
    }

    /** @param array<string, int|string> $params */
    private function record(Request $request, string $name, array $params = []): void
    {
        if (self::enabled() && $request->hasSession()) {
            $request->session()->push(self::SESSION_KEY, ['name' => $name, 'params' => $params]);
        }
    }
}
