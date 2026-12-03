<?php

namespace App\Http\Controllers;

use App\Exceptions\RemoteImageException;
use App\Models\Action;
use App\Models\Activity;
use App\Models\User;
use App\Services\RemoteImageFetcher;
use App\Services\SubjectWrappedService;
use App\Services\UserWrappedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * A user's Wrapped: the animated story of their year (#2507).
 *
 * Private to its owner whatever the profile's public setting; an admin may
 * open anyone's, which is recorded in the activity log.
 */
class WrappedController extends Controller
{
    public function __construct(
        private readonly UserWrappedService $wrapped,
        private readonly SubjectWrappedService $subjects,
    ) {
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
            'name' => (string) $user->name,
            'wrapped' => $wrapped,
            'label' => $user->name.', it\'s here',
            'heading' => $isOwner ? 'Your' : 'Their',
            // the video is the owner's to make
            'images' => $isOwner ? route('users.wrapped.image', ['user' => $user->id, 'year' => $year]) : null,
            'back' => $back,
            // on to the whole site's year (#2525), when there is one
            'more' => $this->subjects->offeredYear(null) === $year
                ? ['url' => route('wrapped.site', ['year' => $year]), 'label' => 'The whole city\'s year']
                : null,
        ]);
    }

    /**
     * One photo of the owner's Wrapped, served from the site. The share video
     * is recorded from a canvas, and a canvas that has drawn a photo from
     * another origin can't be recorded: the photo storage sends no CORS
     * headers. Only a URL that is in the stored Wrapped is fetched.
     */
    public function image(Request $request, RemoteImageFetcher $fetcher, User $user, int $year): Response
    {
        // the video is the owner's to make: an admin passes every gate, so compare the ids
        abort_unless($this->user->id === $user->id, 403);
        abort_unless($this->wrapped->isYear($year), 404);

        $src = $request->query('src');
        $wrapped = $this->wrapped->row($user, $year);
        abort_unless(is_string($src) && $wrapped->exists && in_array($src, $this->wrapped->imageUrls($wrapped), true), 404);

        try {
            [$body, $mime] = $fetcher->fetch($src, fn (UploadedFile $file) => [(string) file_get_contents($file->getPathname()), $file->getClientMimeType()]);
        } catch (RemoteImageException) {
            abort(404);
        }

        return response($body, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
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
