<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PruneExpiredSessionsTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/prune-sessions-'.uniqid();
        File::makeDirectory($this->path);
        config(['session.driver' => 'file', 'session.files' => $this->path, 'session.lifetime' => 60]);
        app('session')->forgetDrivers();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    public function test_only_expired_sessions_are_deleted(): void
    {
        File::put($this->path.'/live', 'x');
        File::put($this->path.'/expired', 'x');
        File::put($this->path.'/.gitignore', '*');
        touch($this->path.'/live', time() - 59 * 60);
        touch($this->path.'/expired', time() - 61 * 60);
        touch($this->path.'/.gitignore', time() - 61 * 60);

        $this->artisan('session:prune-expired')
            ->expectsOutputToContain('Removed 1 expired session(s)')
            ->assertSuccessful();

        $this->assertFileExists($this->path.'/live');
        $this->assertFileDoesNotExist($this->path.'/expired');
        $this->assertFileExists($this->path.'/.gitignore');
    }

    public function test_web_requests_never_sweep_and_the_schedule_does(): void
    {
        $this->assertSame(0, config('session.lottery')[0]);

        $scheduled = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'session:prune-expired'));

        $this->assertNotNull($scheduled);
        $this->assertSame('20 * * * *', $scheduled->expression);
    }
}
