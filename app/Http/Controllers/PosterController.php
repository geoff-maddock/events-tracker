<?php

namespace App\Http\Controllers;

use App\Enums\EventTimeWindow;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Series;
use App\Models\Tag;
use App\Services\Posters\Poster;
use App\Services\Posters\PosterBuilder;
use App\Services\Posters\PosterPage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Event posters: a list of upcoming events drawn as a picture to save and post
 * elsewhere. Admins only for now (the routes say so). Only public events and
 * venues are ever on one (PosterBuilder); the layout and palette are picked.
 */
class PosterController extends Controller
{
    public function __construct(private readonly PosterBuilder $builder, private readonly PosterPage $page)
    {
        parent::__construct();
    }

    /** Tonight, this weekend or this week, with the same optional ?tag= as those pages. */
    public function window(Request $request, string $window): View
    {
        $timeWindow = EventTimeWindow::tryFrom($window) ?? abort(404);
        $range = $timeWindow->range();

        $slug = $request->query('tag');
        $tag = is_string($slug) && '' !== $slug ? (Tag::where('slug', $slug)->first() ?? abort(404)) : null;

        $events = Event::query()
            ->occurringBetween($range['start'], $range['end'])
            ->when($tag, fn (Builder $query) => $query->whereHas('tags', fn ($q) => $q->where('tags.id', $tag?->id)));

        $title = $timeWindow->label().($tag ? ' · '.$tag->name : '');
        $back = url($timeWindow->path()).($tag ? '?tag='.urlencode($tag->slug) : '');

        return $this->show($request, $this->builder->build($events, $title, "What's on", $back, $timeWindow->label(), [$range['start'], $range['end']]), $tag?->slug);
    }

    public function tag(Request $request, Tag $tag): View
    {
        $events = Event::query()->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id));

        return $this->show($request, $this->builder->build($events, (string) $tag->name, 'Coming up', route('tags.show', $tag), (string) $tag->name), (string) $tag->slug);
    }

    /** An artist's, venue's or promoter's page: the events it's on, and a venue's events there. */
    public function entity(Request $request, Entity $entity): View
    {
        abort_unless($entity->isVisibleTo($this->user), 404);

        $events = Event::query()->where(function (Builder $query) use ($entity) {
            $query->whereHas('entities', fn ($q) => $q->where('entities.id', $entity->id))
                ->orWhere('events.venue_id', $entity->id);
        });

        return $this->show($request, $this->builder->build($events, (string) $entity->name, 'Coming up', route('entities.show', $entity), (string) $entity->name));
    }

    public function series(Request $request, Series $series): View
    {
        abort_unless($series->isVisibleTo($this->user), 404);

        $events = Event::query()->where('events.series_id', $series->id);

        return $this->show($request, $this->builder->build($events, (string) $series->name, 'Coming up', route('series.show', $series), (string) $series->name));
    }

    /** Events from the tags, pages and series the signed-in user follows (as on Your Radar). */
    public function following(Request $request): View
    {
        $events = Event::query()->recommendedFor($this->user ?? abort(403));

        return $this->show($request, $this->builder->build($events, 'From pages I follow', 'Coming up', route('radar'), 'Your Radar'));
    }

    /** A hand-picked list: ?ids=3,10,12 */
    public function events(Request $request): View
    {
        $ids = $this->builder->pickedIds($request->query('ids'));

        $events = Event::query()->whereIn('events.id', $ids);

        // one event: its own poster, named after it
        $one = 1 === count($ids) ? Event::query()->public()->find($ids[0]) : null;
        if ($one instanceof Event) {
            return $this->show($request, $this->builder->build($events, (string) $one->name, 'Go see', route('events.show', $one), (string) $one->name));
        }

        return $this->show($request, $this->builder->build($events, 'Hand-picked', 'Go see', route('events.index'), 'Events'));
    }

    /**
     * The card-size photo of a public event, served from the site. Saving a
     * poster draws it on a canvas, and a canvas that has drawn a photo from
     * another origin can't be saved: the photo storage sends no CORS headers.
     */
    public function photo(Event $event): Response
    {
        $photo = $event->isVisibleTo(null) ? $event->getPrimaryPhoto() : null;
        abort_if(null === $photo, 404);

        // the card variant, or the bigger ones when it hasn't been made
        $disk = Storage::disk('external');
        $path = collect([$photo->getStorageCard(), $photo->getStorageLarge(), $photo->getStoragePath()])
            ->filter()->unique()->first(fn (string $candidate) => $disk->exists($candidate));
        abort_if(null === $path, 404);

        return response((string) $disk->get($path), 200, [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function show(Request $request, Poster $poster, ?string $leadTag = null): View
    {
        return $this->page->view($request, $poster, $leadTag);
    }
}
