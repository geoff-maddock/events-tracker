<?php

namespace App\Http\Controllers;

use App\Services\PendingActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A signed-out visitor's Follow or "I'm going" (#2578): remember it and send
 * them to sign in. Nothing is followed here; PendingActions does it once they
 * are signed in and verified.
 */
class PendingActionController extends Controller
{
    public function __construct(private readonly PendingActions $pending)
    {
    }

    public function start(Request $request, string $action, string $type, int $id): RedirectResponse
    {
        // a member who reaches this (an old tab) clicks the real button instead
        if (null !== $request->user()) {
            return redirect()->back();
        }

        abort_unless($this->pending->remember($request, $action, $type, $id), 404);

        return redirect()->route('login');
    }
}
