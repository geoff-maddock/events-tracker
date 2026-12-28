<?php

namespace App\Providers;

use App\Models\Entity;
use App\Models\Event;
use App\Models\Series;
use App\Services\FeedbackPromptService;
use App\Services\FollowOffer;
use App\Services\Outreach\OutreachQueue;
use App\Services\SubjectWrappedService;
use App\Services\UserWrappedService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class ViewComposerServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the application services.
     *
     * @return void
     */
    public function boot()
    {
        $this->composeFeedbackPrompt();
        $this->composeSubjectWrapped();
        $this->composeOutreachTabs();
        $this->composeFollowOffer();
    }

    /**
     * The follow card on an event its creator has just added (#2602). No query
     * for anyone else. Route::has: a route cache from before the deploy.
     */
    private function composeFollowOffer(): void
    {
        view()->composer('events.show-tw', function ($view) {
            $event = $view->getData()['event'] ?? null;

            $view->with('followOffer', $event instanceof Event && Route::has('onboarding.event.follow')
                ? app(FollowOffer::class)->forEvent($event, Auth::user())
                : null);
        });
    }

    /**
     * The counts on the outreach tabs (Review, Follow-ups): two count queries,
     * on every outreach page, so each tab says what is waiting.
     */
    private function composeOutreachTabs(): void
    {
        view()->composer('outreach.partials.tabs-tw', function ($view) {
            $queue = app(OutreachQueue::class);

            $view->with('tabCounts', [
                'review' => $queue->reviewable()->count(),
                'follow-ups' => $queue->followUps()->count(),
            ]);
        });
    }

    /**
     * The Wrapped banners of entity and series pages and of the home page
     * (#2521), December 1 to January 7. Composers on those three views, so
     * every way into a page gets its banner; outside the season each is a
     * date check and no query.
     */
    private function composeSubjectWrapped(): void
    {
        view()->composer(['entities.show-tw', 'series.show-tw'], function ($view) {
            $data = $view->getData();
            $subject = $data['entity'] ?? $data['series'] ?? null;

            $view->with('wrappedOffer', $subject instanceof Entity || $subject instanceof Series
                ? app(SubjectWrappedService::class)->offerFor($subject, Auth::user())
                : null);
        });

        view()->composer(['pages.home-tw', 'pages.instagram-tw'], function ($view) {
            $view->with('siteWrappedYear', app(SubjectWrappedService::class)->offeredYear(null));
        });
    }

    /**
     * Register the application services.
     *
     * @return void
     */
    public function register()
    {
    }

    /**
     * Share the pending feedback prompt and the seasonal Wrapped prompt, if
     * any, with the main layout.
     *
     * Scoped to the one layout rather than '*' on purpose: AppServiceProvider
     * already registers a wildcard composer, and a second one would fire on
     * every partial render. FeedbackPromptService short-circuits on the
     * feature flag before touching the database.
     */
    private function composeFeedbackPrompt(): void
    {
        view()->composer('layouts.app-tw', function ($view) {
            $service = app(FeedbackPromptService::class);
            $user = Auth::user();
            $request = request();

            $invitation = $service->mayDisplayInRequest(request(), $user)
                ? $service->pendingFor($user)
                : null;

            $view->with('feedbackPrompt', $invitation ? $service->payload($invitation) : null);

            // The seasonal Wrapped offer (#2507), December 1 to January 7: the
            // "Watch your Wrapped?" prompt and the link in the user menu, both
            // only until the user has watched it or dismissed the prompt. A
            // view composer rather than a flash on login: sessions slide for
            // weeks, so a regular visitor may never log in during the season.
            // Outside it this is a date check and no query; in it, one indexed
            // lookup once the user has watched or dismissed.
            $offer = $request->isMethod('GET') ? app(UserWrappedService::class)->promptFor($user) : null;
            $view->with('wrappedPrompt', $offer);
            $view->with('wrappedYear', $offer['year'] ?? null);
        });
    }
}
