<?php

namespace App\Http\Controllers;

use App\Models\OutreachSuggestion;
use App\Models\User;
use App\Services\Outreach\OutreachQueue;
use App\Services\Outreach\SuggestionReviewer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The outreach review queue: addresses contact discovery found, each waiting
 * for an admin to accept or reject. There is deliberately no bulk accept.
 */
class OutreachSuggestionsController extends Controller
{
    protected const PER_PAGE = 50;

    public function __construct(
        private readonly OutreachQueue $queue,
        private readonly SuggestionReviewer $reviewer,
    ) {
        $this->middleware(['auth', 'can:admin']);
        parent::__construct();
    }

    /**
     * Pending suggestions for pages that can be contacted, oldest first.
     */
    public function index(Request $request): View
    {
        $suggestions = $this->reviewable()
            ->with('entity:id,name,slug')
            ->orderBy('outreach_suggestions.created_at')
            ->orderBy('outreach_suggestions.id')
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        $shared = $this->reviewer->sharedForPage($suggestions->getCollection());

        return view('outreach.review-tw', [
            'suggestions' => $suggestions,
            'shared' => $shared,
            'reviewer' => $this->reviewer,
            'counts' => ['review' => $suggestions->total()],
        ]);
    }

    public function accept(Request $request, OutreachSuggestion $suggestion): RedirectResponse
    {
        $this->ensureReviewable($suggestion);

        // only a pending suggestion is accepted; a decided one is left as it is
        if ($suggestion->status !== OutreachSuggestion::STATUS_PENDING) {
            $this->alreadyDecided($suggestion);

            return back();
        }

        try {
            $contact = $this->reviewer->accept($suggestion, $this->admin($request));
        } catch (\DomainException) {
            // decided by someone else in the meantime
            $this->alreadyDecided($suggestion->refresh());

            return back();
        }

        flash()->success('Contact added', $contact->email.' is now a contact for '.$suggestion->entity->name.'. It gets no automatic mail until they get in touch.');

        return back();
    }

    public function reject(Request $request, OutreachSuggestion $suggestion): RedirectResponse
    {
        $this->ensureReviewable($suggestion);
        $everywhere = $request->boolean('everywhere');

        if ($suggestion->status === OutreachSuggestion::STATUS_ACCEPTED) {
            flash()->message('Already added', $suggestion->email.' is already a contact for '.$suggestion->entity->name.'. Remove it from the page instead.');

            return back();
        }

        $this->reviewer->reject($suggestion, $this->admin($request), $everywhere);

        flash()->success('Rejected', $everywhere
            ? $suggestion->email.' will not be suggested again for any page.'
            : $suggestion->email.' will not be suggested again for '.$suggestion->entity->name.'.');

        return back();
    }

    /**
     * Reject every pending suggestion posted from the page being viewed.
     */
    public function rejectShown(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::PER_PAGE],
            'ids.*' => ['integer'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $admin = $this->admin($request);

        $suggestions = $this->reviewable()->whereIn('outreach_suggestions.id', $ids)->get();
        foreach ($suggestions as $suggestion) {
            $this->reviewer->reject($suggestion, $admin);
        }

        $n = $suggestions->count();
        flash()->success('Rejected', $n === 1 ? 'Rejected 1 address.' : 'Rejected '.$n.' addresses.');

        return back();
    }

    private function alreadyDecided(OutreachSuggestion $suggestion): void
    {
        if ($suggestion->status === OutreachSuggestion::STATUS_REJECTED) {
            flash()->message('Not added', $suggestion->email.' was already rejected.');
        } else {
            flash()->message('Already decided', $suggestion->email.' was already accepted for '.$suggestion->entity->name.'.');
        }
    }

    /**
     * Pending suggestions on pages that can be contacted (never Draft or Unlisted).
     *
     * @return Builder<OutreachSuggestion>
     */
    private function reviewable(): Builder
    {
        return OutreachSuggestion::query()
            ->pending()
            ->whereIn('outreach_suggestions.entity_id', $this->queue->candidates()->select('entities.id'));
    }

    /**
     * A suggestion for a Draft or Unlisted page is not shown, so it can't be decided either.
     */
    private function ensureReviewable(OutreachSuggestion $suggestion): void
    {
        abort_unless($this->queue->candidates()->whereKey($suggestion->entity_id)->exists(), 404);
    }

    private function admin(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
