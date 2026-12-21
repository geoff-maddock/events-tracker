<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Follow;
use App\Models\ResponseType;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use App\Services\PendingActions;
use App\Services\Signup\SignupFormToken;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A signed-out visitor's Follow or "I'm going" is kept through sign in, sign up
 * and email verification, and done once they are a verified member (#2578).
 *
 * Sign-in goes through real requests (POST /login, /register, the signed
 * verification link), not actingAs(), so the session round trip is what is tested.
 */
class GuestPendingActionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const PASSWORD = 'pending-action-password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Notification::fake();
        // the registration form is captcha-gated; make the rule a no-op here
        Validator::extend('captcha', fn () => true);
    }

    private function member(bool $verified = true): User
    {
        return User::factory()->create([
            'user_status_id' => UserStatus::ACTIVE,
            'email_verified_at' => $verified ? now() : null,
            'password' => Hash::make(self::PASSWORD),
        ]);
    }

    private function entity(array $attrs = []): Entity
    {
        return Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE, ...$attrs]);
    }

    private function event(array $attrs = []): Event
    {
        return Event::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'start_at' => now()->addDays(3), ...$attrs]);
    }

    private function start(string $action, string $type, int $id, ?string $from = null): \Illuminate\Testing\TestResponse
    {
        $headers = null === $from ? [] : ['Referer' => $from];

        return $this->get(route('pending-action.start', compact('action', 'type', 'id')), $headers);
    }

    private function login(User $user): \Illuminate\Testing\TestResponse
    {
        $response = $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    private function register(string $email): \Illuminate\Testing\TestResponse
    {
        $response = $this->post('/register', [
            'name' => 'New Follower',
            'email' => $email,
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'g-recaptcha-response' => 'valid-captcha-token',
            SignupFormToken::FIELD => SignupFormToken::issue(time() - 10),
        ]);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
            absolute: false
        );
    }

    private function follows(User $user, string $type, int $id): bool
    {
        return Follow::where(['user_id' => $user->id, 'object_type' => $type, 'object_id' => $id])->exists();
    }

    private function attends(User $user, Event $event): bool
    {
        return EventResponse::where(['user_id' => $user->id, 'event_id' => $event->id, 'response_type_id' => ResponseType::ATTENDING])->exists();
    }

    #[Test]
    public function guests_see_follow_and_im_going_on_the_four_pages(): void
    {
        $entity = $this->entity();
        $series = Series::factory()->create();
        $tag = Tag::factory()->create();
        $event = $this->event();

        $this->get(route('entities.show', $entity))->assertOk()
            ->assertSee(route('pending-action.start', ['action' => 'follow', 'type' => 'entity', 'id' => $entity->id]), false);
        $this->get(route('series.show', $series))->assertOk()
            ->assertSee(route('pending-action.start', ['action' => 'follow', 'type' => 'series', 'id' => $series->id]), false);
        $this->get(route('tags.show', $tag))->assertOk()
            ->assertSee(route('pending-action.start', ['action' => 'follow', 'type' => 'tag', 'id' => $tag->id]), false);
        $this->get(route('events.show', $event))->assertOk()
            ->assertSee(route('pending-action.start', ['action' => 'attend', 'type' => 'event', 'id' => $event->id]), false)
            ->assertSee("I'm going", false);
    }

    #[Test]
    public function the_event_card_star_takes_a_guest_to_sign_in_for_that_event(): void
    {
        $event = $this->event();

        $html = view('events.card-tw', ['event' => $event, 'month' => '', 'signedIn' => false, 'user' => null])->render();

        $this->assertStringContainsString(route('pending-action.start', ['action' => 'attend', 'type' => 'event', 'id' => $event->id]), $html);
        $this->assertStringNotContainsString('href="'.route('login').'"', $html);
    }

    #[Test]
    public function an_existing_member_follows_after_signing_in_and_is_back_on_the_page(): void
    {
        $member = $this->member();
        $entity = $this->entity(['name' => 'Spirit']);
        $page = route('entities.show', $entity);

        $this->start('follow', 'entity', $entity->id, $page)->assertRedirect(route('login'));
        $this->assertFalse($this->follows($member, 'entity', $entity->id), 'clicking as a guest changes nothing');

        $this->get(route('login'))->assertOk()->assertSee('Sign in to follow Spirit');

        $this->login($member)
            ->assertSessionHasNoErrors()
            ->assertRedirect($page)
            ->assertSessionHas('flash_message.message', "You're following Spirit");

        $this->assertTrue($this->follows($member, 'entity', $entity->id));
        $this->assertNull(session(PendingActions::SESSION_KEY), 'done once');
    }

    #[Test]
    public function an_existing_member_follows_a_tag_and_a_series_and_attends_from_a_card_on_a_list(): void
    {
        $member = $this->member();
        $tag = Tag::factory()->create();
        $series = Series::factory()->create();
        $event = $this->event();

        $this->start('follow', 'tag', $tag->id, route('tags.show', $tag));
        $this->login($member)->assertRedirect(route('tags.show', $tag));
        $this->assertTrue($this->follows($member, 'tag', $tag->id));
        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        $this->start('follow', 'series', $series->id, route('series.show', $series));
        $this->login($member)->assertRedirect(route('series.show', $series));
        $this->assertTrue($this->follows($member, 'series', $series->id));
        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        // the card star on a list: back to the list, not the event
        $this->start('attend', 'event', $event->id, url('/events?page=2'));
        $this->login($member)
            ->assertRedirect(url('/events?page=2'))
            ->assertSessionHas('flash_message.message', "You're going to {$event->name}");
        $this->assertTrue($this->attends($member, $event));
    }

    #[Test]
    public function a_new_account_attends_once_it_verifies_and_is_back_on_the_event(): void
    {
        $event = $this->event(['name' => 'Night Market']);
        $page = route('events.show', $event);

        $this->start('attend', 'event', $event->id, $page)->assertRedirect(route('login'));
        $this->get(route('register'))->assertOk()->assertSee('Sign up to save Night Market to your list');

        // signed up: back on the event, nothing done until the email is verified
        $this->register('new-follower@example.com')
            ->assertSessionHasNoErrors()
            ->assertRedirect($page)
            ->assertSessionHas('show_verification_notice');
        $user = User::where('email', 'new-follower@example.com')->firstOrFail();
        $this->assertFalse($this->attends($user, $event));

        $this->get($this->verificationUrl($user))
            ->assertRedirect($page)
            ->assertSessionHas('verified', true)
            ->assertSessionHas('flash_message.message', "You're going to Night Market");
        $this->assertTrue($this->attends($user, $event));
    }

    #[Test]
    public function a_new_account_that_verifies_in_another_browser_still_follows(): void
    {
        $entity = $this->entity(['name' => 'Rock Room']);
        $page = route('entities.show', $entity);

        $this->start('follow', 'entity', $entity->id, $page);
        $this->register('other-browser@example.com')->assertRedirect($page);
        $user = User::where('email', 'other-browser@example.com')->firstOrFail();

        // the mail app opens the link in a browser with none of this session
        $this->post('/logout');
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get($this->verificationUrl($user))->assertRedirect($page);
        $this->assertTrue($this->follows($user, 'entity', $entity->id));
    }

    #[Test]
    public function an_unverified_member_signing_in_waits_for_verification(): void
    {
        $member = $this->member(verified: false);
        $entity = $this->entity();
        $page = route('entities.show', $entity);

        $this->start('follow', 'entity', $entity->id, $page);
        $this->login($member)->assertRedirect($page);
        $this->assertFalse($this->follows($member, 'entity', $entity->id));

        $this->get($this->verificationUrl($member))->assertRedirect($page);
        $this->assertTrue($this->follows($member, 'entity', $entity->id));
    }

    #[Test]
    public function a_member_who_resets_their_password_still_follows(): void
    {
        $member = $this->member();
        $entity = $this->entity(['name' => 'Shred Shed']);
        $page = route('entities.show', $entity);

        $this->start('follow', 'entity', $entity->id, $page);
        $this->get(route('login'))->assertSee('Sign in to follow Shred Shed');

        // "Forgot password?" in the same browser
        $this->post('/password/email', ['email' => $member->email])->assertSessionHasNoErrors();
        $token = null;
        Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post('/password/reset', [
            'token' => $token,
            'email' => $member->email,
            'password' => 'a-new-password-1234',
            'password_confirmation' => 'a-new-password-1234',
        ])->assertSessionHasNoErrors()
            ->assertRedirect($page)
            ->assertSessionHas('flash_message.message', "You're following Shred Shed");
        $this->app['auth']->forgetGuards();

        $this->assertTrue($this->follows($member, 'entity', $entity->id));
    }

    #[Test]
    public function an_off_site_referer_returns_to_the_page_itself(): void
    {
        $member = $this->member();
        $entity = $this->entity();

        $this->start('follow', 'entity', $entity->id, 'https://evil.example.com/phish');
        $this->login($member)->assertRedirect(route('entities.show', $entity));
    }

    #[Test]
    public function pages_a_guest_cannot_see_and_wrong_pairs_are_refused(): void
    {
        $unlisted = $this->entity(['entity_status_id' => EntityStatus::UNLISTED]);
        $private = $this->event(['visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        $event = $this->event();

        $this->start('follow', 'entity', $unlisted->id)->assertNotFound();
        $this->start('attend', 'event', $private->id)->assertNotFound();
        $this->start('follow', 'event', $event->id)->assertNotFound();
        $this->get('/sign-in-to/delete/entity/1')->assertNotFound();
        $this->assertNull(session(PendingActions::SESSION_KEY));
    }

    #[Test]
    public function plain_sign_in_is_unchanged_and_members_keep_the_post_buttons(): void
    {
        $member = $this->member();
        $entity = $this->entity();

        $this->login($member)->assertRedirect('/');

        $this->get(route('entities.show', $entity))->assertOk()
            ->assertSee(route('entities.follow', ['id' => $entity->id]), false)
            ->assertDontSee(route('pending-action.start', ['action' => 'follow', 'type' => 'entity', 'id' => $entity->id]), false);

        // a member reaching the guest link (an old tab) is sent back, nothing written
        $this->start('follow', 'entity', $entity->id, route('entities.show', $entity))->assertRedirect(route('entities.show', $entity));
        $this->assertFalse($this->follows($member, 'entity', $entity->id));
    }

    #[Test]
    public function a_suspended_account_signing_in_does_not_follow(): void
    {
        $member = $this->member();
        $member->update(['user_status_id' => UserStatus::SUSPENDED]);
        $entity = $this->entity();

        $this->start('follow', 'entity', $entity->id, route('entities.show', $entity));
        $this->login($member);

        $this->assertFalse($this->follows($member, 'entity', $entity->id));
    }
}
