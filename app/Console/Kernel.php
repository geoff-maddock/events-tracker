<?php

namespace App\Console;

use App\Console\Commands\AdminActivitySummary;
use App\Console\Commands\AdminTest;
use App\Console\Commands\AutomateInstagramPosts;
use App\Console\Commands\RollupEntityStats;
use App\Console\Commands\CleanupExports;
use App\Console\Commands\CreateSeriesEvents;
use App\Console\Commands\GenerateFeedbackInvitations;
use App\Console\Commands\InitializeEventShares;
use App\Console\Commands\MonitorCheck;
use App\Console\Commands\Notify;
use App\Console\Commands\NotifyEntities;
use App\Console\Commands\NotifyWeekly;
use App\Console\Commands\PostDiscordDigest;
use App\Console\Commands\PostDiscordReminders;
use App\Console\Commands\PruneTempImages;
use App\Console\Commands\UserCleanup;
use App\Exceptions\MonitoringAlert;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Notify::class,
        AdminTest::class,
        AdminActivitySummary::class,
        NotifyEntities::class,
        NotifyWeekly::class,
        UserCleanup::class,
        AutomateInstagramPosts::class,
        InitializeEventShares::class,
        CleanupExports::class,
        PruneTempImages::class,
        CreateSeriesEvents::class,
        GenerateFeedbackInvitations::class,
        PostDiscordReminders::class,
        PostDiscordDigest::class,
        RollupEntityStats::class,
        MonitorCheck::class,
    ];

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // WEEKLY
        // schedule weekly update email of events each user is attending or interested in
        $schedule->command('notifyWeekly')->weekly()->mondays()->timezone('America/New_York')->at('5:00');

        // schedule weekly admin activity summary (7 days)
        $schedule->command('admin:activity-summary 7')->weekly()->mondays()->timezone('America/New_York')->at('6:00');

        // MONTHLY
        // schedule monthly admin activity summary (30 days) on the first of each month
        $schedule->command('admin:activity-summary 30')->monthly()->timezone('America/New_York')->at('6:00');

        // schedule monthly entity outreach reminder on the first of each month
        $schedule->command('notifyEntities')->monthly()->timezone('America/New_York')->at('7:00');

        // DAILY
        // schedule daily user cleanup process
        $schedule->command('userCleanup')->daily()->timezone('America/New_York')->at('07:00');

        // schedule daily cleanup of old export files
        // rebuild yesterday's entity follows/clicks/responses for the owner dashboard
        $schedule->command('entities:rollup-stats')->daily()->timezone('America/New_York')->at('02:30');

        $schedule->command('cleanup:exports')->daily()->timezone('America/New_York')->at('03:00');

        // schedule daily cleanup of abandoned create-form image uploads
        $schedule->command('images:prune-temp')->daily()->timezone('America/New_York')->at('03:30');

        // housekeeping (#2392): nothing else ever deletes these
        // the session lottery is off, so this is what deletes expired sessions
        $schedule->command('session:prune-expired')->hourlyAt(20);
        $schedule->command('cache:prune-expired')->daily()->timezone('America/New_York')->at('04:15');
        $schedule->command('clicks:prune')->daily()->timezone('America/New_York')->at('04:30');
        $schedule->command('searches:prune')->daily()->timezone('America/New_York')->at('04:35');
        // failed jobs are kept 30 days for debugging
        $schedule->command('queue:prune-failed --hours=720')->daily()->timezone('America/New_York')->at('04:40');
        // API tokens a day past their expiry
        $schedule->command('sanctum:prune-expired --hours=24')->daily()->timezone('America/New_York')->at('04:45');

        // generate proactive feedback invitations for recently finished events,
        // and expire stale ones (issue #1998). No-ops unless FEEDBACK_ENABLED.
        $schedule->command('feedback:generate')->daily()->timezone('America/New_York')->at('10:00');

        // schedule daily creation of next series events
        // Off by choice (#2112): run `php artisan series:create-events --dry-run`, then without it, by hand
        // $schedule->command('series:create-events')->daily()->timezone('America/New_York')->at('04:00');

        // schedule daily email of events each user is attending today
        $schedule->command('notify')->daily()->timezone('America/New_York')->at('09:00');

        // a weekly test email to the admin; it ran daily, one of the volume levers in #2083
        $schedule->command('adminTest')->weekly()->mondays()->timezone('America/New_York')->at('12:00');

        // update the sitemap once per week
        $schedule->command('sitemap:generate')->daily()->timezone('America/New_York')->at('5:00');

        // EVERY 30 MINUTES
        // automate Instagram posts for events
        // runs every 30 minutes, Monday through Friday, from 9 AM to 5 PM (Eastern Time)
        $schedule->command('instagram:autopost')
            ->everyThirtyMinutes()
            ->timezone('America/New_York')
            ->between('9:00', '17:00')
            ->weekdays()
            // a slow run must not overlap the next and post the same events twice
            ->withoutOverlapping(60);

        // EVERY 5 MINUTES
        // look up what Bandcamp and SoundCloud links can play, a few at a time, so that
        // no page or player has to wait for them (#1645)
        $schedule->command('audio:refresh')->everyFiveMinutes()->withoutOverlapping(30);

        // DISCORD (issue #2058). Both no-op unless DISCORD_ENABLED is set.
        // Reminders for events starting in N days, per target.
        $schedule->command('discord:reminders')->daily()->timezone('America/New_York')->at('11:00');

        // Hourly, but each run serves only the targets whose configured digest
        // day and hour match — per-target scheduling from one cron entry, so
        // adding a channel never means editing this file.
        // No withoutOverlapping: a skipped hour would drop that hour's targets
        // for the week, and the ledger already makes a second post a no-op.
        $schedule->command('discord:digest')->hourly()->timezone('America/New_York');

        // MONITORING (#2399)
        // Reports a stalled queue or an expiring Instagram token. Its Sentry
        // cron monitor is the heartbeat for the scheduler as a whole: if cron
        // or schedule:run stops, the check-ins stop and Sentry raises an issue.
        $schedule->command('monitor:check')
            ->everyFifteenMinutes()
            ->sentryMonitor('scheduler-heartbeat', checkInMargin: 10, maxRuntime: 5, failureIssueThreshold: 2);

        // A command that exits non-zero without throwing is otherwise silent
        // (cron sends the output to /dev/null).
        foreach ($schedule->events() as $event) {
            $event->onFailure(function () use ($event) {
                $command = $event->getSummaryForDisplay();

                MonitoringAlert::send(
                    'scheduled:'.$command,
                    'Scheduled command failed (exit code '.($event->exitCode ?? 'unknown').'): '.$command
                );
            });
        }
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
