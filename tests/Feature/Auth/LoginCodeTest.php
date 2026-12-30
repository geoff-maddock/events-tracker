<?php

namespace Tests\Feature\Auth;

use App\Mail\LoginCodeMail;
use App\Models\Activity;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Follow;
use App\Models\LoginCode;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Signup\SignupFormToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Signing in and signing up with a code sent by email (#2581), through real
 * requests, so the session that ties a code to its browser is tested too.
 */
class LoginCodeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const EMAIL = 'code-visitor@example.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Mail::fake();
        Notification::fake();
        Cache::flush();
        // the form is captcha-gated; make the rule a no-op here
        Validator::extend('captcha', fn () => true);
    }

    private function ask(string $email = self::EMAIL, array $overrides = []): TestResponse
    {
        return $this->post(route('login.code.send'), ['email' => $email, 'g-recaptcha-response' => 'ok', ...$overrides]);
    }

    private function type(string $code, array $extra = []): TestResponse
    {
        $response = $this->post(route('login.code.verify'), ['code' => $code, ...$extra]);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    /** the code in the newest email */
    private function code(): string
    {
        return Mail::sent(LoginCodeMail::class)->last()->code;
    }

    private function wrong(): string
    {
        return $this->code() === '000000' ? '000001' : '000000';
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create([
            'email' => self::EMAIL,
            'user_status_id' => UserStatus::ACTIVE,
            'email_verified_at' => now(),
            'password' => Hash::make('the-old-password'),
            ...$attrs,
        ]);
    }

    private function assertSignedInAs(User $user): void
    {
        $this->get(route('login.code'))->assertRedirect('/');
        $this->assertSame($user->id, auth()->id());
    }

    private function assertNotSignedIn(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get('/login')->assertOk();
        $this->assertGuest();
    }

    #[Test]
    public function a_new_visitor_goes_from_follow_to_following_in_one_browser(): void
    {
        $entity = Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE]);
        $page = route('entities.show', $entity);

        $this->get(route('pending-action.start', ['action' => 'follow', 'type' => 'entity', 'id' => $entity->id]), ['Referer' => $page])
            ->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee(route('login.code'), false);
        $this->get(route('login.code'))->assertOk()->assertSee('Sign in to follow '.$entity->name);

        $this->ask()->assertRedirect(route('login.code'));
        $this->get(route('login.code'))->assertOk()->assertSee(self::EMAIL)->assertSee('one-time-code', false);
        $this->type($this->code())->assertRedirect($page);

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertTrue(Follow::where(['user_id' => $user->id, 'object_type' => 'entity', 'object_id' => $entity->id])->exists());

        // back on the page, signed in, told how to pick a name
        $this->get($page)->assertOk()->assertSee('choose your name')->assertSee($user->name);
        $this->assertSame($user->id, auth()->id());
    }

    #[Test]
    public function signing_up_makes_a_verified_active_account_that_shows_no_part_of_the_address(): void
    {
        $this->ask();
        $this->type($this->code())->assertRedirect('/');

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(UserStatus::ACTIVE, (int) $user->user_status_id);
        $this->assertNotNull($user->profile);
        $this->assertSame(0, $user->risk_score);
        $this->assertMatchesRegularExpression('/^Member \d{5}$/', $user->name);
        $this->assertTrue(Activity::where(['object_table' => 'User', 'object_id' => $user->id, 'action_id' => 1])->exists());
        // the code was the verification: no link is sent as well
        Notification::assertNothingSent();
        $this->assertSignedInAs($user);
    }

    #[Test]
    public function a_risky_sign_up_waits_for_approval(): void
    {
        config(['signup.risk_threshold' => 2]);

        $this->ask('someone@example.xyz');
        $this->type($this->code());

        $user = User::where('email', 'someone@example.xyz')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(UserStatus::PENDING, (int) $user->user_status_id);
    }

    #[Test]
    public function the_first_chosen_name_changes_the_profile_address(): void
    {
        $this->ask();
        $this->type($this->code());
        $user = User::where('email', self::EMAIL)->firstOrFail();

        $user->update(['name' => 'Night Owl']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'slug' => 'night-owl']);

        $user->update(['name' => 'Day Owl']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Day Owl', 'slug' => 'night-owl']);
    }

    #[Test]
    public function a_member_signs_in_and_keeps_their_password(): void
    {
        $user = $this->member();
        $password = $user->password;

        $this->ask('  Code-Visitor@Example.com ');
        // as people paste it
        $code = $this->code();
        $this->type(substr($code, 0, 3).' '.substr($code, 3), ['remember' => '1'])
            ->assertRedirect('/')
            ->assertCookie(auth()->guard('web')->getRecallerName());

        $this->assertSame(1, User::where('email', self::EMAIL)->count());
        $this->assertSame($password, $user->fresh()->password);
        $this->assertSignedInAs($user);
    }

    #[Test]
    public function a_code_works_once(): void
    {
        $user = $this->member();
        $this->ask();
        $code = $this->code();
        $this->type($code);
        $this->assertSignedInAs($user);
        $this->post('/logout');
        $this->assertSame(0, LoginCode::count());

        $this->type($code);
        $this->assertNotSignedIn();
    }

    #[Test]
    public function a_code_expires(): void
    {
        $this->member();
        $this->ask();

        $this->travel(11)->minutes();
        $this->type($this->code())->assertSessionHasErrors(['code' => 'That code no longer works. Send a new one below.']);
        $this->assertNotSignedIn();
    }

    #[Test]
    public function five_wrong_tries_end_a_code(): void
    {
        $user = $this->member();
        $this->ask();

        for ($i = 0; $i < 5; ++$i) {
            $this->type($this->wrong())->assertSessionHasErrors('code');
        }
        $this->type($this->code())->assertSessionHasErrors('code');
        $this->assertNotSignedIn();

        // each wrong one is logged as a failed login
        $this->assertSame(6, Activity::where(['object_id' => $user->id, 'action_id' => 14])->count());

        // and a new code still works
        $this->post(route('login.code.resend'))->assertRedirect(route('login.code'));
        $this->type($this->code());
        $this->assertSignedInAs($user);
    }

    #[Test]
    public function a_new_code_replaces_the_one_before(): void
    {
        $this->ask();
        $first = $this->code();
        $this->post(route('login.code.resend'));

        if ($first !== $this->code()) {
            $this->type($first)->assertSessionHasErrors('code');
            $this->assertNotSignedIn();
        }
        $this->assertSame(1, LoginCode::count());
    }

    #[Test]
    public function a_code_only_works_in_the_browser_that_asked(): void
    {
        $user = $this->member();
        $this->ask();
        $code = $this->code();
        $session = session()->all();

        // another browser, which asked for no code
        $this->flushSession();
        $this->type($code)->assertRedirect(route('login.code'))->assertSessionHas('error');
        $this->assertNotSignedIn();

        // one that asks for the same address doesn't cancel the first
        $this->flushSession();
        $this->ask();

        $this->flushSession();
        $this->withSession($session)->type($code);
        $this->assertSignedInAs($user);
    }

    #[Test]
    public function an_address_gets_a_limited_number_of_codes_an_hour_and_a_day(): void
    {
        $limit = config('signup.codes.per_address_per_hour');

        for ($i = 0; $i < $limit; ++$i) {
            $this->flushSession();
            $this->ask()->assertSessionHasNoErrors();
        }
        $this->ask()->assertSessionHasErrors('email');
        // a differently typed address is the same one
        $this->ask(strtoupper(self::EMAIL))->assertSessionHasErrors('email');
        // so is a resend
        $this->post(route('login.code.resend'))->assertSessionHasErrors('email');
        $this->ask('someone-else@example.com')->assertSessionHasNoErrors();
        Mail::assertSentCount($limit + 1);

        $this->travel(61)->minutes();
        $this->ask()->assertSessionHasNoErrors();
        config(['signup.codes.per_address_per_day' => 5]);
        $this->ask()->assertSessionHasErrors('email');
    }

    #[Test]
    public function an_ip_gets_a_limited_number_of_codes(): void
    {
        config(['signup.codes.per_ip_per_hour' => 2]);

        $this->ask('one@example.com')->assertSessionHasNoErrors();
        $this->ask('two@example.com')->assertSessionHasNoErrors();
        $this->ask('three@example.com')->assertSessionHasErrors('email');
        Mail::assertSentCount(2);
    }

    #[Test]
    public function the_answer_is_the_same_with_and_without_an_account(): void
    {
        $this->member();

        $this->ask()->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $known = str_replace(self::EMAIL, 'X', strip_tags((string) $this->get(route('login.code'))->getContent()));
        $this->flushSession();
        $this->ask('nobody-here@example.com')->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $unknown = str_replace('nobody-here@example.com', 'X', strip_tags((string) $this->get(route('login.code'))->getContent()));

        $body = fn (string $page) => trim((string) preg_replace('/\s+/', ' ', substr($page, (int) strpos($page, 'We sent a 6-digit code'), 400)));
        $this->assertSame($body($known), $body($unknown));
    }

    #[Test]
    public function the_code_is_hashed_at_rest(): void
    {
        $this->ask();

        $row = LoginCode::firstOrFail();
        $this->assertNotSame(hash('sha256', $this->code()), $row->code_hash);
        $this->assertSame(64, strlen($row->code_hash));
    }

    #[Test]
    public function the_sign_up_checks_apply(): void
    {
        $this->post(route('login.code.send'), ['email' => self::EMAIL])->assertSessionHasErrors('g-recaptcha-response');
        $this->ask(self::EMAIL, [SignupFormToken::HONEYPOT => 'https://spam.example'])->assertSessionHasErrors(SignupFormToken::HONEYPOT);
        $this->ask('someone@mailinator.com')->assertSessionHasErrors('email');
        $this->ask('not an address')->assertSessionHasErrors('email');
        Mail::assertNothingSent();
    }

    #[Test]
    public function a_suspended_or_banned_member_is_not_signed_in(): void
    {
        $user = $this->member();

        foreach ([UserStatus::SUSPENDED, UserStatus::BANNED] as $status) {
            $user->update(['user_status_id' => $status]);
            $this->ask();
            $this->type($this->code())->assertRedirect(route('login'))->assertSessionHas('error');
            $this->assertNotSignedIn();
        }
    }

    #[Test]
    public function a_code_verifies_a_password_sign_up_and_drops_its_password(): void
    {
        $user = $this->member(['email_verified_at' => null, 'user_status_id' => UserStatus::PENDING]);
        $user->createToken('made before');

        $this->ask();
        $this->type($this->code())->assertRedirect('/');
        $this->assertSignedInAs($user);

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(UserStatus::ACTIVE, (int) $user->user_status_id);
        $this->assertFalse(Hash::check('the-old-password', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    #[Test]
    public function an_address_an_account_was_changed_to_does_not_open_it(): void
    {
        $user = $this->member(['email_verified_at' => null]);
        $user->forceFill(['email_change_pending_at' => now()])->save();

        $this->ask();
        $this->type($this->code())->assertRedirect(route('login'))->assertSessionHas('error');

        $this->assertNotSignedIn();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    #[Test]
    public function a_lookalike_address_gets_the_code_sent_to_the_member(): void
    {
        $this->member(['email' => 'john@example.com']);

        // MySQL finds john@ for jöhn@
        $this->ask('jöhn@example.com');

        Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo('john@example.com'));
        Mail::assertSentCount(1);
    }

    #[Test]
    public function starting_again_forgets_the_address(): void
    {
        $this->ask();
        $this->post(route('login.code.restart'))->assertRedirect(route('login.code'));

        $this->get(route('login.code'))->assertOk()->assertDontSee(self::EMAIL)->assertSee('name="email"', false);
        $this->assertSame(0, LoginCode::count());
    }

    #[Test]
    public function the_email_says_the_code_and_how_long_it_lasts(): void
    {
        $mail = new LoginCodeMail('012345', 10);

        $mail->assertHasSubject('012345 is your '.config('app.app_name').' code');
        $mail->assertSeeInHtml('012345');
        $mail->assertSeeInText('10 minutes');
    }

    /**
     * What Google Analytics is told (#2579).
     *
     * @param array<string, mixed>|null $member null for an address with no account
     * @param list<string>              $events
     */
    #[Test]
    #[DataProvider('counted')]
    public function a_code_is_counted_as_a_sign_up_or_a_sign_in(?array $member, array $events): void
    {
        config(['app.analytics' => 'G-TEST123']);
        if (null !== $member) {
            $this->member($member);
        }

        $this->ask();
        $this->type($this->wrong());
        $this->assertFalse(session()->has('funnel_events'));

        $this->type($this->code())->assertRedirect('/');
        $recorded = session('funnel_events');

        $this->assertSame($events, array_column($recorded, 'name'));
        $this->assertSame(['method' => 'code'], $recorded[0]['params']);
    }

    public static function counted(): array
    {
        return [
            'a new account' => [null, ['sign_up', 'verify']],
            'a member' => [[], ['login']],
            'a member who never opened the verification link' => [['email_verified_at' => null], ['login', 'verify']],
        ];
    }
}
