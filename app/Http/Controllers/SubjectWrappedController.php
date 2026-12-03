<?php

namespace App\Http\Controllers;

use App\Exceptions\RemoteImageException;
use App\Models\Action;
use App\Models\Activity;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Series;
use App\Models\SubjectWrapped;
use App\Models\Tag;
use App\Services\RemoteImageFetcher;
use App\Services\SubjectWrappedBuilder;
use App\Services\SubjectWrappedService;
use App\Services\UserWrappedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * The Wrapped of something that isn't a user (#2521): the same story viewer
 * as a user's, telling the year of a tag (#2523), an entity (#2522), a series
 * (#2524) or the whole site (#2525).
 *
 * Whoever may watch one may also save it as a video. SubjectWrappedPolicy
 * says who that is.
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
     * An entity's year: for whoever can edit it, and for anyone once one of
     * them has made it public (#2522).
     */
    public function entity(Entity $entity, ?int $year = null): View|RedirectResponse
    {
        return $this->play($entity, $year, route('entities.show', ['entity' => $entity->slug]));
    }

    /**
     * A series' year, on the same terms as an entity's (#2524).
     */
    public function series(Series $series, ?int $year = null): View|RedirectResponse
    {
        // 404 rather than 403, as the series page does, so a private series can't be probed
        abort_unless($series->isVisibleTo($this->user), 404);

        return $this->play($series, $year, route('series.show', ['series' => $series->slug]));
    }

    /**
     * The whole site's year, for anyone (#2525).
     */
    public function site(?int $year = null): View|RedirectResponse
    {
        return $this->play(null, $year, url('/'));
    }

    /**
     * Make an entity's or a series' Wrapped public, or private again: the
     * switch on its last card.
     */
    public function publish(Request $request, SubjectWrapped $wrapped): JsonResponse
    {
        abort_unless(in_array($wrapped->subject_type, [SubjectWrapped::ENTITY, SubjectWrapped::SERIES], true), 404);
        $this->authorize('publish', $wrapped);

        $subject = $wrapped->subject();
        abort_unless(null !== $subject, 404);
        $public = $request->boolean('public');
        // an unlisted entity is for admins only, and so is its year
        abort_if($public && $subject instanceof Entity && EntityStatus::UNLISTED === (int) $subject->entity_status_id, 422, 'An unlisted entity\'s Wrapped can\'t be made public.');

        $this->wrapped->setPublic($wrapped, $public);
        Activity::log($subject, $this->user, Action::UPDATE, sprintf('Made its %d Wrapped %s', $wrapped->year, $public ? 'public' : 'private'));

        return response()->json(['public' => $public]);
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
            // the route runs in a session, so nothing between here and the browser should keep it
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function play(Entity|Tag|Series|null $subject, ?int $year, string $back): View|RedirectResponse
    {
        $year ??= $this->season->seasonYear() ?? $this->season->now()->year - 1;
        abort_unless($this->season->isYear($year), 404);

        $row = $this->wrapped->row($subject, $year);
        // a private one sends a guest to sign in, as any page for members does
        if (!$this->user && !$row->isPublic()) {
            return redirect()->guest(route('login'));
        }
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
            // the make-public switch, for whoever may flip it
            // not for an unlisted entity, whose year stays with admins
            'publish' => $this->user?->can('publish', $wrapped) && !$wrapped->isAlwaysPublic()
                && !($subject instanceof Entity && EntityStatus::UNLISTED === (int) $subject->entity_status_id)
                ? ['url' => route('wrapped.publish', ['wrapped' => $wrapped->id]), 'public' => $wrapped->isPublic()]
                : null,
            'description' => sprintf('%s on Arcane City in %d: the shows, the rooms and who played.', $name, $year),
            'preview' => $wrapped->payload['flyers'][0] ?? null,
        ]);
    }
}
