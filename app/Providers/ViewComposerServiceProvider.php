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

            // The seasonal "Watch your Wrapped?" prompt (#2507), December 1 to
            // January 31. A view composer rather than a flash on login:
            // sessions slide for weeks, so a regular visitor may never log in
            // during the season. Outside it this is a date check and no query;
            // in it, one indexed lookup once the user has watched or dismissed.
            // 'wrappedYear' also puts the Wrapped link in the user menu.
            $wrapped = app(UserWrappedService::class);
            $view->with('wrappedYear', $user ? $wrapped->seasonYear() : null);
            $view->with('wrappedPrompt', $request->isMethod('GET') ? $wrapped->promptFor($user) : null);
        });
    }
}
