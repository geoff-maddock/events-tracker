<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Trial of a player that keeps playing across page changes (#2607, phase 0).
 *
 * A handful of plain pages, off unless config('player.trial') is set. The bar
 * itself is resources/assets/js/player-trial.js.
 */
class PlayerTrialController extends Controller
{
    public const PAGES = 4;

    public function show(int $page = 1): View
    {
        $this->abortUnlessAvailable($page);

        return view('player.trial-tw', [
            'page' => $page,
            'next' => $page % self::PAGES + 1,
        ]);
    }

    /**
     * A form save, which answers with a redirect as the site's own forms do.
     */
    public function store(int $page): RedirectResponse
    {
        $this->abortUnlessAvailable($page);

        return redirect()->route('player.trial', ['page' => $page % self::PAGES + 1]);
    }

    private function abortUnlessAvailable(int $page): void
    {
        abort_unless((bool) config('player.trial') && $page >= 1 && $page <= self::PAGES, 404);
    }
}
