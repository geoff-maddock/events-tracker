<?php

namespace App\Http\Controllers;

use App\Models\Action;
use App\Models\Activity;
use App\Models\User;
use App\Services\UserWrappedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * A user's Wrapped: the animated story of their year (#2507).
 *
 * Private to its owner whatever the profile's public setting; an admin may
 * open anyone's, which is recorded in the activity log.
 */
class WrappedController extends Controller
{
    public function __construct(private readonly UserWrappedService $wrapped)
    {
        parent::__construct();
    }

    /**
     * Play the Wrapped. It is computed here the first time it is opened, and
     * again once a day while its year is still running.
     */
    public function show(User $user, ?int $year = null): View|RedirectResponse
    {
        $year ??= $this->wrapped->seasonYear()
            ?? ($this->wrapped->availableYears($user)[0] ?? $this->wrapped->now()->year - 1);

        abort_unless($this->wrapped->isYear($year), 404);
        $this->authorize('view', $this->wrapped->row($user, $year));

        $viewer = $this->user;
        $isOwner = $viewer->id === $user->id;
        $back = $isOwner ? route('users.show', ['user' => $user->id]) : route('wrapped.admin.index', ['year' => $year]);

        // the year's Wrapped opens on December 1; an admin can look at it early
        if (!$this->wrapped->isOpen($year) && $isOwner) {
            flash()->message('Not yet', sprintf('Your %d Wrapped opens on December 1.', $year));

            return redirect($back);
        }

        $wrapped = $this->wrapped->get($user, $year);
        if (!$wrapped) {
            flash()->message('No Wrapped', $isOwner
                ? sprintf('There\'s no %d Wrapped for you: you didn\'t mark any shows as attending that year.', $year)
                : sprintf('%s marked no shows as attending in %d.', $user->name, $year));

            return redirect($back);
        }

        if ($isOwner) {
            $this->wrapped->markViewed($wrapped);
        } else {
            // Activity::log() runs the message through sprintf(), so a % in the name is escaped
            Activity::log($user, $viewer, Action::VIEW, sprintf('Viewed %d Wrapped of %s', $year, str_replace('%', '%%', (string) $user->name)));
        }

        return view('wrapped.show', [
            'owner' => $user,
            'wrapped' => $wrapped,
            'isOwner' => $isOwner,
            'back' => $back,
        ]);
    }

    /**
     * "Not now" on the prompt: it doesn't come back for that year.
     */
    public function dismiss(User $user, int $year): JsonResponse
    {
        // the owner's choice alone: an admin passes every gate, so compare the ids
        abort_unless($this->user->id === $user->id, 403);
        abort_unless($this->wrapped->isYear($year), 404);

        $this->wrapped->dismiss($user, $year);

        return response()->json(['success' => true]);
    }
}
