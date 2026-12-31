<?php

namespace Tests;

use App\Exceptions\Handler;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp():void
    {
        parent::setUp();

        $this->withoutVite();

        // Prevent tests from depending on external S3/Spaces configuration.
        Storage::fake('external');

        // No test may deliver mail. phpunit.xml sets MAIL_DRIVER=array too,
        // but that is only honoured when the suite is run through that file —
        // this holds even when it is not, and survives a test that rewrites
        // mail config itself.
        //
        // ArrayTransport rather than Mail::fake(): the message is still fully
        // built and rendered, so a broken Blade template in a Mailable still
        // fails the test that exercises it. It just never reaches a transport.
        //
        // config/mail.php is the modern format, so the transport comes from
        // mail.default and mail.mailers.*. Do not set mail.driver here: a
        // truthy value at that key sends MailManager down its pre-6.x BC
        // branch, where the whole mail config is passed to the transport
        // factory and mail.mailers is ignored.
        config(['mail.default' => 'array']);

        // No test may reach the network either. Without this the Discord suite
        // sent live requests to discord.com using factory-generated webhook
        // URLs, and Discord's real 404s and 503s were what drove the failure
        // path that emailed the admin.
        //
        // This is the guarantee; Http::fake() in a test is how that test opts
        // back in. An unfaked request now throws instead of silently escaping.
        Http::preventStrayRequests();

        // replaces disableExceptionHandling
        // disabled due to Token mismatch on post - not sure when this is needed
        $this->withoutExceptionHandling();
    }

    /**
     * Signing in replaces the password hash that AuthenticateSession keeps in the
     * session. actingAs() skips the sign-in, so a test that switches users would
     * otherwise be signed out as if the first user's password had changed.
     */
    public function be(Authenticatable $user, $guard = null)
    {
        $session = $this->app['session'];

        foreach (['web', 'sanctum'] as $name) {
            $session->forget('password_hash_'.$name);
        }

        return parent::be($user, $guard);
    }

    protected function signIn($user = null)
    {
        $user = $user ?: User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $this->actingAs($user);

        return $this;
    }
}
