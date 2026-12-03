<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserWrapped;
use App\Services\UserWrappedService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin view of the Wrapped (#2507): who has one for a year, whether it has
 * been generated, watched or dismissed, and a way to open or rebuild it.
 *
 * Opening a user's Wrapped goes through WrappedController, which logs it.
 */
class WrappedAdminController extends Controller
{
    protected const PER_PAGE = 25;

    public function __construct(private readonly UserWrappedService $wrapped)
    {
        $this->middleware(['auth', 'can:admin']);
        parent::__construct();
    }

    /**
     * The users who marked a show of the year as attending, with the state of
     * their Wrapped. A search narrows it by name or email.
     */
    public function index(Request $request): View
    {
        $thisYear = $this->wrapped->now()->year;
        $year = (int) $request->query('year', (string) ($this->wrapped->seasonYear() ?? $thisYear));
        $year = max(1990, min($thisYear, $year));
        $search = trim((string) $request->query('q', ''));

        $inYear = fn ($events) => $events->occurringBetween($year.'-01-01 00:00:00', $year.'-12-31 23:59:59');

        $users = User::query()
            ->whereHas('attendingEvents', $inYear)
            ->when('' !== $search, fn (Builder $query) => $query->where(function (Builder $match) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $match->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like);
            }))
            ->withCount(['attendingEvents as shows_count' => $inYear])
            ->orderByDesc('shows_count')
            ->orderBy('users.name')
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        $rows = UserWrapped::query()
            ->where('year', $year)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->keyBy('user_id');

        $stored = UserWrapped::query()->where('year', $year);

        return view('wrapped.admin-tw', [
            'users' => $users,
            'rows' => $rows,
            'year' => $year,
            'years' => range($thisYear, max(1990, $thisYear - 10)),
            'search' => $search,
            'counts' => [
                'generated' => (clone $stored)->whereNotNull('generated_at')->count(),
                'watched' => (clone $stored)->whereNotNull('viewed_at')->count(),
                'dismissed' => (clone $stored)->whereNotNull('dismissed_at')->count(),
            ],
        ]);
    }

    /**
     * Rebuild a user's Wrapped now, keeping its watched and dismissed marks.
     */
    public function regenerate(User $user, int $year): RedirectResponse
    {
        abort_unless($this->wrapped->isYear($year), 404);

        if ($this->wrapped->generate($user, $year)) {
            flash()->success('Regenerated', sprintf('%s\'s %d Wrapped has been rebuilt.', $user->name, $year));
        } else {
            flash()->error('Nothing to build', sprintf('%s marked no shows as attending in %d.', $user->name, $year));
        }

        return back();
    }
}
