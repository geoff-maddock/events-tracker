<?php

namespace App\Http\Controllers;

use App\Helpers\BotDetector;
use App\Models\ClickTrack;
use App\Models\Event;
use App\Models\Series;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class ClickTrackController extends Controller
{
    /**
     * Redirect to an event's ticket link. Following the link counts nothing, since
     * crawlers do that too: a click is counted by countEvent() (#2584).
     *
     * @param Request $request
     * @param int $id
     * @return RedirectResponse
     */
    public function redirectEvent(Request $request, int $id): RedirectResponse
    {
        // Find the event
        $event = Event::find($id);
        // a private event's ticket link is no more public than the event
        abort_if($event && !$event->isVisibleTo(Auth::user()), 404);

        // If event doesn't exist or has no ticket link, redirect to event page
        if (!$event || !$event->ticket_link) {
            if ($event) {
                return redirect()->route('events.show', $event->id);
            }
            // a tracking link for a missing event is a dead URL, not the homepage
            abort(404);
        }

        return redirect()->away($this->attachReferralParams($event->ticket_link));
    }

    /**
     * Redirect to a series' ticket link; a click is counted by countSeries().
     *
     * @param Request $request
     * @param int $id
     * @return RedirectResponse
     */
    public function redirectSeries(Request $request, int $id): RedirectResponse
    {
        // Find the series
        $series = Series::find($id);
        abort_if($series && !$series->isVisibleTo(Auth::user()), 404);

        // If series doesn't exist or has no ticket link, redirect to series page
        if (!$series || !$series->ticket_link) {
            if ($series) {
                return redirect()->route('series.show', $series);
            }
            // a tracking link for a missing series is a dead URL, not the homepage
            abort(404);
        }

        return redirect()->away($this->attachReferralParams($series->ticket_link));
    }

    /**
     * Count a click on an event's ticket link, sent by the page it was clicked on
     * (resources/assets/js/count.js).
     */
    public function countEvent(Request $request, int $id): Response
    {
        $event = Event::findOrFail($id);
        abort_unless($event->ticket_link && $event->isVisibleTo(Auth::user()), 404);

        $this->recordClick($request, $event);

        return response()->noContent();
    }

    /**
     * Count a click on a series' ticket link.
     */
    public function countSeries(Request $request, int $id): Response
    {
        $series = Series::findOrFail($id);
        abort_unless($series->ticket_link && $series->isVisibleTo(Auth::user()), 404);

        $this->recordClick($request, $series);

        return response()->noContent();
    }

    private function recordClick(Request $request, Event|Series $clicked): void
    {
        if (!BotDetector::isPageAction($request)) {
            return;
        }

        ClickTrack::create([
            'event_id' => $clicked instanceof Event ? $clicked->id : null,
            'user_id' => Auth::id(), // null for a guest
            'venue_id' => $clicked->venue_id,
            'promoter_id' => $clicked->promoter_id,
            'tags' => $clicked->tags->pluck('name')->implode(','),
            'user_agent' => $request->userAgent(),
            // a browser set to send no referrer still clicked on one of our pages
            'referrer' => $request->header('referer') ?: $request->getSchemeAndHttpHost(),
            'ip_address' => $request->ip(),
            'clicked_at' => Carbon::now(),
        ]);
    }

    /**
     * Attach referral parameters to the ticket URL
     *
     * @param string $ticketUrl
     * @return string
     */
    private function attachReferralParams(string $ticketUrl): string
    {
        $ticketUrl = trim($ticketUrl);

        // Parse URL to add referral parameters
        $parsedUrl = parse_url($ticketUrl);

        // Ticket links are sometimes stored without a scheme (e.g. "example.com/tickets"),
        // which makes parse_url() omit 'scheme'/'host'. Normalize to https:// and re-parse
        // so the redirect target is well-formed.
        if ($parsedUrl === false || !isset($parsedUrl['scheme'])) {
            $parsedUrl = parse_url('https://' . ltrim($ticketUrl, '/'));
        }

        // If the link is still unparseable / has no host, return it untouched rather than
        // throwing on a missing array key.
        if (!is_array($parsedUrl) || !isset($parsedUrl['host'])) {
            return $ticketUrl;
        }

        $query = [];

        if (isset($parsedUrl['query'])) {
            parse_str($parsedUrl['query'], $query);
        }

        // Add referral parameter
        $query['ref'] = config('app.name', 'events-tracker');

        // Rebuild URL with parameters
        $newQuery = http_build_query($query);
        $redirectUrl = ($parsedUrl['scheme'] ?? 'https') . '://' . $parsedUrl['host'];

        if (isset($parsedUrl['port'])) {
            $redirectUrl .= ':' . $parsedUrl['port'];
        }
        
        if (isset($parsedUrl['path'])) {
            $redirectUrl .= $parsedUrl['path'];
        }
        
        if ($newQuery) {
            $redirectUrl .= '?' . $newQuery;
        }
        
        if (isset($parsedUrl['fragment'])) {
            $redirectUrl .= '#' . $parsedUrl['fragment'];
        }

        return $redirectUrl;
    }
}
