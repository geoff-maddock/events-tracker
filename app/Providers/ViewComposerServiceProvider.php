<?php

namespace App\Providers;

use App\Services\FeedbackPromptService;
use App\Services\UserWrappedService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Auth;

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

            // The seasonal Wrapped offer (#2507), December 1 to January 31: the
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
