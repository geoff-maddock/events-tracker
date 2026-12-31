<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A changed password ends the account's other sessions, remember cookies and tokens.
 *
 * As in AccountStatusEnforcedTest, requests sign in with a real session value,
 * cookie or token, not `actingAs()`.
 */
class PasswordChangeSessionsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const OLD = 'zz-Old-pass-19';

    private const NEW = 'zz-New-pass-20';

    private const HASH_KEY = 'password_hash_web';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    private function user(): User
    {
        return User::factory()->create([
            'user_status_id' => UserStatus::ACTIVE,
            'password' => bcrypt(self::OLD),
            'email_verified_at' => now(),
        ]);
    }

    private function guard(): SessionGuard
    {
        $guard = Auth::guard('web');
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return $guard;
    }

    /**
     * The session of a browser that signed in with the user's password of now.
     *
     * @return array<string, mixed>
     */
    private function sessionOf(User $user): array
    {
        return [
            $this->guard()->getName() => $user->id,
            self::HASH_KEY => $this->guard()->hashPasswordForCookie($user->password),
        ];
    }

    private function rememberCookie(User $user): string
    {
        return $user->id.'|'.$user->remember_token.'|'.$this->guard()->hashPasswordForCookie($user->password);
    }

    /**
     * Change it as something other than this browser would.
     */
    private function changeElsewhere(User $user): User
    {
        $user = User::findOrFail($user->id);
        $user->password = self::NEW;
        $user->save();

        return $user;
    }

    /**
     * The next request starts with nobody on the guards, as it would in a new process.
     */
    private function nextRequest(): static
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');

        return $this;
    }

    #[Test]
    public function an_older_session_is_signed_out_and_told_why(): void
    {
        $user = $this->user();
        $session = $this->sessionOf($user);
        $this->changeElsewhere($user);

        $this->nextRequest()->withSession($session)->get('/events/create')
            ->assertRedirect(route('login'))
            ->assertSessionMissing($this->guard()->getName())
            ->assertSessionMissing(self::HASH_KEY)
            ->assertSessionHas('sign_in_reason');

        $this->nextRequest()->get(route('login'))->assertOk()->assertSee('Your password was changed');
    }

    #[Test]
    public function an_older_session_is_signed_out_on_a_public_page_too(): void
    {
        $user = $this->user();
        $session = $this->sessionOf($user);
        $this->changeElsewhere($user);

        $this->nextRequest()->withSession($session)->get('/events')->assertRedirect(route('login'));
        $this->nextRequest()->get('/events')->assertOk();
        $this->assertGuest('web');
    }

    #[Test]
    public function an_older_session_is_refused_by_the_api(): void
    {
        $user = $this->user();
        $session = $this->sessionOf($user);
        $fromSite = ['Referer' => 'http://localhost/'];

        $this->nextRequest()->withSession($session)->getJson('/api/auth/me', $fromSite)->assertOk();

        $this->changeElsewhere($user);

        $this->nextRequest()->withSession($session)->getJson('/api/auth/me', $fromSite)->assertUnauthorized();
    }

    #[Test]
    public function an_older_remember_cookie_signs_nobody_in(): void
    {
        $user = $this->user();
        $cookie = $this->rememberCookie($user);
        $name = $this->guard()->getRecallerName();

        $this->nextRequest()->withCookie($name, $cookie)->get('/events/create')->assertOk();
        $this->flushSession();

        $this->changeElsewhere($user);

        $this->nextRequest()->withCookie($name, $cookie)->get('/events/create')->assertRedirect(route('login'));
    }

    #[Test]
    public function a_session_from_before_this_check_stays_signed_in_and_is_checked_from_then_on(): void
    {
        $user = $this->user();

        $this->withSession([$this->guard()->getName() => $user->id])->get('/events/create')
            ->assertOk()
            ->assertSessionHas(self::HASH_KEY);

        $this->changeElsewhere($user);

        $this->nextRequest()->get('/events/create')->assertRedirect(route('login'));
    }

    #[Test]
    public function an_unrelated_change_ends_nothing(): void
    {
        $user = $this->user();
        $user->createToken('phone');
        $session = $this->sessionOf($user);
        $user->update(['name' => 'Another Name']);

        $this->nextRequest()->withSession($session)->get('/events/create')->assertOk();
        $this->assertSame(1, $user->tokens()->count());
    }

    #[Test]
    public function the_emailed_reset_signs_in_here_and_ends_the_tokens(): void
    {
        $user = $this->user();
        $user->createToken('phone');
        $other = User::factory()->create();
        $other->createToken('phone');

        $this->nextRequest()->post('/password/reset', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => self::NEW,
            'password_confirmation' => self::NEW,
        ])->assertRedirect();

        $this->nextRequest()->get('/events/create')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
    }

    #[Test]
    public function the_api_reset_ends_the_tokens(): void
    {
        config(['app.password_reset_secret' => 'the-secret']);
        $user = $this->user();
        $token = $user->createToken('phone')->plainTextToken;

        $this->postJson('/api/user/reset-password', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => self::NEW,
            'secret' => 'the-secret',
        ])->assertOk();

        $this->nextRequest()->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    #[Test]
    public function an_admin_reset_ends_the_users_sessions_and_not_the_admins(): void
    {
        $user = $this->user();
        $user->createToken('phone');
        $admin = $this->admin();

        $this->resetAsAdmin($admin, $user);
        $this->nextRequest()->get('/events/create')->assertOk();
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertSame(0, $user->tokens()->count());

        $this->flushSession();
        $this->nextRequest()->withSession($this->sessionOf($user))->get('/events/create')->assertRedirect(route('login'));
    }

    #[Test]
    public function changing_your_own_password_keeps_this_browser_signed_in_and_remembered(): void
    {
        $admin = $this->admin();
        $name = $this->guard()->getRecallerName();

        $this->withCookie($name, $this->rememberCookie($admin));
        $response = $this->resetAsAdmin($admin, $admin);

        $this->assertSame($this->rememberCookie($admin->refresh()), $response->getCookie($name)?->getValue());
        $this->nextRequest()->get('/events/create')->assertOk();
        $this->assertAuthenticatedAs($admin, 'web');
    }

    #[Test]
    public function the_token_that_changed_the_password_is_the_only_one_left(): void
    {
        $user = $this->user();
        $used = $user->createToken('this phone');
        $user->createToken('old phone');

        $this->withToken($used->plainTextToken)
            ->patchJson('/api/users/'.$user->id, ['password' => self::NEW])
            ->assertOk();

        $this->assertSame([$used->accessToken->getKey()], $user->tokens()->pluck('id')->all());
        $this->nextRequest()->withToken($used->plainTextToken)->getJson('/api/auth/me')->assertOk();
    }

    #[Test]
    public function changing_it_through_the_api_from_the_site_keeps_the_session(): void
    {
        $user = $this->user();

        $this->withSession($this->sessionOf($user) + ['_token' => 'csrf'])
            ->patchJson('/api/users/'.$user->id, ['password' => self::NEW], [
                'Referer' => 'http://localhost/',
                'X-CSRF-TOKEN' => 'csrf',
            ])
            ->assertOk();

        $this->nextRequest()->get('/events/create')->assertOk();
    }

    private function admin(): User
    {
        $admin = $this->user();
        $admin->assignGroup('admin');

        return $admin;
    }

    private function resetAsAdmin(User $admin, User $user): \Illuminate\Testing\TestResponse
    {
        return $this->nextRequest()->withSession($this->sessionOf($admin))
            ->post(route('users.resetPassword', ['id' => $user->id]), [
                'password' => self::NEW,
                'password_confirmation' => self::NEW,
            ])
            ->assertRedirect(route('users.show', ['user' => $user]));
    }
}
