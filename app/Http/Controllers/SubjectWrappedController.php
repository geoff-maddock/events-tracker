<?php

namespace App\Http\Controllers;

use App\Exceptions\RemoteImageException;
use App\Models\Entity;
use App\Models\Series;
use App\Models\SubjectWrapped;
use App\Models\Tag;
use App\Services\RemoteImageFetcher;
use App\Services\SubjectWrappedBuilder;
use App\Services\SubjectWrappedService;
use App\Services\UserWrappedService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * The Wrapped of something that isn't a user (#2521): the same story viewer
 * as a user's, telling the year of a tag (#2523).
 *
 * Whoever may watch one may also save it as a video.
 */
class SubjectWrappedController extends Controller
{
    public function __construct(
        private readonly SubjectWrappedService $wrapped,
        private readonly UserWrappedService $season,
    ) {
        parent::__construct();
    }

    /**
     * A tag's year, for anyone.
     */
    public function tag(Tag $tag, ?int $year = null): View|RedirectResponse
    {
        return $this->play($tag, $year, route('tags.show', ['tag' => $tag->slug]));
    }

    /**
     * One photo of a stored Wrapped, served from the site. The share video is
     * recorded from a canvas, and a canvas that has drawn a photo from another
     * origin can't be recorded: the photo storage sends no CORS headers. Only
     * a URL that is in the stored Wrapped is fetched.
     */
    public function image(Request $request, RemoteImageFetcher $fetcher, SubjectWrapped $wrapped): Response
    {
        $this->authorize('view', $wrapped);

        $src = $request->query('src');
        abort_unless(is_string($src) && in_array($src, SubjectWrappedBuilder::photoUrls($wrapped->payload), true), 404);

        try {
            [$body, $mime] = $fetcher->fetch($src, fn (UploadedFile $file) => [(string) file_get_contents($file->getPathname()), $file->getClientMimeType()]);
        } catch (RemoteImageException) {
            abort(404);
        }

        return response($body, 200, [
            'Content-Type' => $mime,
            // a public Wrapped's photos are public ones; a private one's stay in the browser that asked
            'Cache-Control' => ($wrapped->isPublic() ? 'public' : 'private').', max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function play(Entity|Tag|Series|null $subject, ?int $year, string $back): View|RedirectResponse
    {
        $year ??= $this->season->seasonYear() ?? $this->season->now()->year - 1;
        abort_unless($this->season->isYear($year), 404);

        $row = $this->wrapped->row($subject, $year);
        $this->authorize('view', $row);

        $name = $subject ? (string) $subject->name : (string) config('app.app_name');

        // the year's Wrapped opens on December 1; an admin can look at it early
        if (!$this->season->isOpen($year) && !$this->user?->isAdmin()) {
            flash()->message('Not yet', sprintf('The %d Wrapped of %s opens on December 1.', $year, $name));

            return redirect($back);
        }

        $wrapped = $this->wrapped->get($subject, $year);
        if (!$wrapped) {
            flash()->message('No Wrapped', sprintf('%s doesn\'t have enough public shows in %d for a Wrapped yet.', $name, $year));

            return redirect($back);
        }

        return view('wrapped.show', [
            'name' => $name,
            'wrapped' => $wrapped,
            'label' => $name.', the year in shows',
            'heading' => null,
            'images' => route('wrapped.image', ['wrapped' => $wrapped->id]),
            'back' => $back,
            'description' => sprintf('%s on Arcane City in %d: the shows, the rooms and who played.', $name, $year),
            'preview' => $wrapped->payload['flyers'][0] ?? null,
        ]);
    }
}
