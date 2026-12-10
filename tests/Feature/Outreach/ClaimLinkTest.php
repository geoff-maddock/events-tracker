<?php

namespace Tests\Feature\Outreach;

use App\Mail\EntityClaimSubmitted;
use App\Models\Contact;
use App\Models\Entity;
use App\Models\EntityClaim;
use App\Models\EntityStatus;
use App\Models\OutreachMessage;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Outreach\ClaimLinkUsedException;
use App\Services\Outreach\OutreachClaims;
use App\Services\Signup\SignupFormToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Personal claim links (/claim/{token}): opening one changes nothing, and
 * confirming it files a pending claim in the normal approval queue.
 *
 * Sign-in goes through real requests (POST /login, /register), not actingAs(),
 * so the session round trip and the redirects after it are what is tested.
 */
class ClaimLinkTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const PASSWORD = 'claim-link-password';

    private const INVALID = 'This link is no longer valid';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Mail::fake();
        config(['app.admin' => 'admin@arcane.test']);
    }

    private function user(bool $verified = true): User
    {
        return User::factory()->create([
            'user_status_id' => UserStatus::ACTIVE,
            'email_verified_at' => $verified ? now() : null,
            'password' => Hash::make(self::PASSWORD),
        ]);
    }

    private function login(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
    }

    private function message(array $attrs = [], array $entityAttrs = []): OutreachMessage
    {
        $owner = $this->user();
        $entity = Entity::factory()->create(array_merge([
            'name' => 'Spirit Hall',
            'entity_status_id' => EntityStatus::ACTIVE,
            'created_by' => $owner->id,
        ], $entityAttrs));
        $entity->syncOwners([$owner->id]);

        $contact = Contact::create(['name' => 'Booking', 'email' => 'booking@spirit.test']);
        $contact->auto_mail_hold = true;
        $contact->save();
        $entity->contacts()->attach($contact);

        return OutreachMessage::factory()->create(array_merge([
            'entity_id' => $entity->id,
            'address' => 'booking@spirit.test',
            'contact_id' => $contact->id,
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => Carbon::parse('2026-12-09 15:00'),
            'claim_token' => Str::random(40),
            'claim_expires_at' => now()->addDays(90),
        ], $attrs));
    }

    private function link(OutreachMessage $message): string
    {
        return route('outreach.claim.show', $message->claim_token);
    }

    #[Test]
    public function opening_the_link_does_not_use_it_up(): void
    {
        $message = $this->message();

        $this->get($this->link($message))->assertOk()->assertSee('Claim Spirit Hall on Arcane City');
        $this->get($this->link($message))->assertOk()->assertSee('Claim Spirit Hall on Arcane City');

        $message->refresh();
        $this->assertNull($message->claim_used_at);
        $this->assertSame(OutreachMessage::STATUS_SENT, $message->status);
        $this->assertDatabaseCount('entity_claims', 0);
    }

    #[Test]
    public function guest_sees_sign_up_and_log_in_and_the_token_is_kept(): void
    {
        $message = $this->message();

        $this->get($this->link($message))
            ->assertOk()
            ->assertSee(route('register'))
            ->assertSee(route('login'))
            ->assertSee('Sign up')
            ->assertSee('Log in')
            ->assertSee('<meta name="robots" content="noindex', false)
            ->assertSessionHas(OutreachClaims::SESSION_KEY, $message->claim_token)
            ->assertSessionHas('url.intended', $this->link($message));
    }

    #[Test]
    public function after_login_the_user_lands_back_on_the_claim_page(): void
    {
        $message = $this->message();
        $user = $this->user();

        $this->get($this->link($message))->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect($this->link($message));
        $this->app['auth']->forgetGuards();

        $this->get($this->link($message))
            ->assertOk()
            ->assertSee('Request to manage this page');
    }

    #[Test]
    public function after_registering_the_user_is_sent_back_to_the_claim_page(): void
    {
        Notification::fake();
        // the registration form is captcha-gated; make the rule a no-op here
        Validator::extend('captcha', fn () => true);
        $message = $this->message();

        $this->get($this->link($message))->assertOk();
        $this->post('/register', [
            'name' => 'New Claimant',
            'email' => 'claimant@example.com',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'g-recaptcha-response' => 'valid-captcha-token',
            SignupFormToken::FIELD => SignupFormToken::issue(time() - 10),
        ])->assertSessionHasNoErrors()->assertRedirect($this->link($message));
        $this->app['auth']->forgetGuards();

        // not verified yet: told to verify first, with no way to confirm
        $this->get($this->link($message))
            ->assertOk()
            ->assertSee('Verify your email first')
            ->assertDontSee('Request to manage this page');

        // the verification link brings them back too
        $user = User::where('email', 'claimant@example.com')->firstOrFail();
        $verify = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
            absolute: false
        );
        $this->get($verify)->assertRedirect($this->link($message));
        $this->app['auth']->forgetGuards();

        $this->get($this->link($message))->assertOk()->assertSee('Request to manage this page');
    }

    #[Test]
    public function without_a_claim_link_registration_still_goes_home(): void
    {
        Notification::fake();
        Validator::extend('captcha', fn () => true);

        $this->post('/register', [
            'name' => 'Plain Member',
            'email' => 'plain@example.com',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'g-recaptcha-response' => 'valid-captcha-token',
            SignupFormToken::FIELD => SignupFormToken::issue(time() - 10),
        ])->assertRedirect('/');
    }

    #[Test]
    public function unverified_user_cannot_confirm(): void
    {
        $message = $this->message();
        $this->login($this->user(verified: false));

        $this->post($this->link($message))->assertRedirect(route('verification.notice'));

        $this->assertDatabaseCount('entity_claims', 0);
        $this->assertNull($message->fresh()->claim_used_at);
    }

    #[Test]
    public function confirm_creates_a_pending_claim_linked_to_the_message_and_marks_it_replied(): void
    {
        $message = $this->message();
        $user = $this->user();
        $this->login($user);

        $this->post($this->link($message))
            ->assertRedirect(route('entities.show', $message->entity));

        $claim = EntityClaim::sole();
        $this->assertSame(EntityClaim::STATUS_PENDING, $claim->status);
        $this->assertSame($user->id, (int) $claim->user_id);
        $this->assertSame($message->entity_id, (int) $claim->entity_id);
        $this->assertSame($message->id, (int) $claim->outreach_message_id);
        $this->assertSame('Via the outreach link sent to booking@spirit.test on 2026-12-09.', $claim->message);
        $this->assertTrue($claim->outreachMessage->is($message));

        $message->refresh();
        $this->assertNotNull($message->claim_used_at);
        $this->assertSame(OutreachMessage::STATUS_REPLIED, $message->status);

        Mail::assertSent(EntityClaimSubmitted::class, fn ($mail) => $mail->hasTo('admin@arcane.test') && $mail->claim->is($claim));

        // a second confirm, or anyone else with the forwarded link, finds it used
        $this->post($this->link($message))->assertRedirect($this->link($message));
        $this->assertSame(1, EntityClaim::count());
    }

    #[Test]
    public function a_declined_message_keeps_its_status_and_the_claim_is_still_filed(): void
    {
        $changed = Carbon::parse('2026-12-10 09:30:00');
        $message = $this->message([
            'status' => OutreachMessage::STATUS_DECLINED,
            'status_changed_at' => $changed,
        ]);
        $user = $this->user();
        $this->login($user);

        $this->post($this->link($message))->assertRedirect(route('entities.show', $message->entity));

        $message->refresh();
        $this->assertSame(OutreachMessage::STATUS_DECLINED, $message->status);
        $this->assertTrue($message->status_changed_at->equalTo($changed));
        $this->assertNotNull($message->claim_used_at);

        $claim = EntityClaim::sole();
        $this->assertSame(EntityClaim::STATUS_PENDING, $claim->status);
        $this->assertSame($message->id, (int) $claim->outreach_message_id);
        $this->assertSame($user->id, (int) $claim->user_id);
    }

    #[Test]
    public function a_second_confirm_with_a_stale_message_is_refused_under_the_lock(): void
    {
        $message = $this->message();
        $first = OutreachMessage::findOrFail($message->id);
        $stale = OutreachMessage::findOrFail($message->id);
        $claims = app(OutreachClaims::class);

        $claims->confirm($first, $this->user());

        // $stale still says unused: only the locked re-read inside confirm() can tell
        $this->assertNull($stale->claim_used_at);
        try {
            $claims->confirm($stale, $this->user());
            $this->fail('A used link was confirmed twice.');
        } catch (ClaimLinkUsedException) {
        }

        $this->assertSame(1, EntityClaim::count());
    }

    #[Test]
    public function confirm_does_not_transfer_ownership(): void
    {
        $message = $this->message();
        $before = $message->entity->owners()->pluck('users.id')->all();
        $user = $this->user();
        $this->login($user);

        $this->post($this->link($message))->assertRedirect();

        $this->assertSame($before, $message->entity->owners()->pluck('users.id')->all());
        $this->assertFalse($message->entity->isOwnedBy($user));
    }

    #[Test]
    public function confirm_does_not_release_the_mail_hold(): void
    {
        $message = $this->message();
        $this->login($this->user());

        $this->post($this->link($message))->assertRedirect();

        $this->assertTrue((bool) Contact::findOrFail($message->contact_id)->auto_mail_hold);
    }

    #[Test]
    public function replied_saved_by_hand_after_a_claim_link_releases_the_mail_hold(): void
    {
        $message = $this->message();
        $this->login($this->user());
        $this->post($this->link($message))->assertRedirect();
        $this->assertSame(OutreachMessage::STATUS_REPLIED, $message->fresh()->status);
        $this->assertTrue((bool) Contact::findOrFail($message->contact_id)->auto_mail_hold);

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->login($this->admin());

        // the log resubmits the same status: the admin says the owner got in touch
        $this->patch(route('outreach.messages.update', $message), ['status' => 'replied', 'notes' => 'Spoke on the phone'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('Spoke on the phone', $message->fresh()->notes);
        $this->assertSame(OutreachMessage::STATUS_REPLIED, $message->fresh()->status);
        $this->assertFalse((bool) Contact::findOrFail($message->contact_id)->auto_mail_hold);
    }

    #[Test]
    public function a_used_link_shows_no_longer_valid_with_the_normal_claim_link(): void
    {
        $message = $this->message(['claim_used_at' => now()->subDay()]);

        $this->get($this->link($message))
            ->assertOk()
            ->assertSee(self::INVALID)
            ->assertSee('You can still ask to manage Spirit Hall')
            ->assertSee(route('entities.claim.create', $message->entity))
            ->assertSee('<meta name="robots" content="noindex', false)
            ->assertSessionMissing(OutreachClaims::SESSION_KEY);
    }

    #[Test]
    public function an_expired_link_shows_no_longer_valid(): void
    {
        $message = $this->message(['claim_expires_at' => now()->subMinute()]);

        $this->get($this->link($message))->assertOk()->assertSee(self::INVALID);

        // and confirming it after the page was opened is refused too
        $this->login($this->user());
        $this->post($this->link($message))->assertRedirect($this->link($message));
        $this->assertDatabaseCount('entity_claims', 0);
    }

    #[Test]
    public function a_link_for_a_deleted_or_unlisted_page_shows_no_longer_valid_not_an_error(): void
    {
        $unlisted = $this->message([], ['entity_status_id' => EntityStatus::UNLISTED]);

        $this->get($this->link($unlisted))
            ->assertOk()
            ->assertSee(self::INVALID)
            ->assertDontSee('Spirit Hall');

        // the guest view applies even to an admin trying the link
        $admin = $this->user();
        $admin->assignGroup('admin');
        $this->login($admin);
        $this->get($this->link($unlisted))->assertOk()->assertSee(self::INVALID);
        $this->post($this->link($unlisted))->assertRedirect($this->link($unlisted));
        $this->assertDatabaseCount('entity_claims', 0);

        $deleted = $this->message();
        $link = $this->link($deleted);
        Entity::withUnlisted()->whereKey($deleted->entity_id)->firstOrFail()->delete();

        $this->get($link)->assertOk()->assertSee(self::INVALID);
    }

    #[Test]
    public function owner_gets_already_yours_and_the_token_is_untouched(): void
    {
        $message = $this->message();
        $owner = $message->entity->owners()->firstOrFail();
        $owner->password = Hash::make(self::PASSWORD);
        $owner->save();
        $this->login($owner);

        $this->get($this->link($message))
            ->assertRedirect(route('entities.show', $message->entity))
            ->assertSessionHas('flash_message.title', 'Already yours');
        $this->post($this->link($message))
            ->assertRedirect(route('entities.show', $message->entity));

        $this->assertNull($message->fresh()->claim_used_at);
        $this->assertDatabaseCount('entity_claims', 0);
    }

    #[Test]
    public function a_pending_claim_gets_already_requested_and_the_token_is_untouched(): void
    {
        $message = $this->message();
        $user = $this->user();
        EntityClaim::create([
            'entity_id' => $message->entity_id,
            'user_id' => $user->id,
            'message' => 'I book every show at this venue and run its Instagram.',
        ]);
        $this->login($user);

        $this->get($this->link($message))
            ->assertRedirect(route('entities.claim.create', $message->entity))
            ->assertSessionHas('flash_message.title', 'Already requested');
        $this->post($this->link($message))
            ->assertRedirect(route('entities.claim.create', $message->entity));

        $this->assertNull($message->fresh()->claim_used_at);
        $this->assertSame(1, EntityClaim::count());
    }

    #[Test]
    public function a_malformed_token_is_a_404(): void
    {
        $this->get('/claim/short')->assertNotFound();
        $this->get('/claim/'.str_repeat('a', 39).'-')->assertNotFound();
        $this->get('/claim/'.str_repeat('a', 41))->assertNotFound();

        // well formed but unknown: the plain invalid page
        $this->get('/claim/'.str_repeat('a', 40))->assertOk()->assertSee(self::INVALID);
    }

    #[Test]
    public function visitor_pages_do_not_say_entity(): void
    {
        $message = $this->message();
        $used = $this->message(['claim_used_at' => now()], ['name' => 'Used Hall']);

        $said = $this->pagesSayingEntity([$this->link($message), $this->link($used)]);

        $this->login($this->user(verified: false));
        $said = array_merge($said, $this->pagesSayingEntity([$this->link($message)]));

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->login($this->user());
        $said = array_merge($said, $this->pagesSayingEntity([$this->link($message)]));

        $this->assertSame([], $said);
    }

    private function admin(): User
    {
        $admin = $this->user();
        $admin->assignGroup('admin');

        return $admin;
    }

    private function filedClaim(OutreachMessage $message, ?User $claimant = null): EntityClaim
    {
        $claim = EntityClaim::create([
            'entity_id' => $message->entity_id,
            'user_id' => ($claimant ?? $this->user())->id,
            'message' => 'Via the outreach link sent to booking@spirit.test on 2026-12-09.',
        ]);
        $claim->outreach_message_id = $message->id;
        $claim->save();

        return $claim;
    }

    #[Test]
    public function claims_queue_shows_the_outreach_badge(): void
    {
        $message = $this->message(['channel' => OutreachMessage::CHANNEL_INSTAGRAM, 'address' => 'spirit<b>pgh']);
        $this->filedClaim($message);
        $plain = EntityClaim::create([
            'entity_id' => Entity::factory()->create()->id,
            'user_id' => $this->user()->id,
            'message' => 'A claim that did not come from outreach at all.',
        ]);

        $this->login($this->admin());

        $this->get(route('entity-claims.index'))
            ->assertOk()
            ->assertSee('From your outreach')
            ->assertSee('Instagram')
            ->assertSee('spirit&lt;b&gt;pgh', false)
            ->assertDontSee('spirit<b>pgh', false)
            ->assertSee('9 Dec 2026');
        $this->assertNull($plain->outreach_message_id);
    }

    #[Test]
    public function the_claims_queue_does_not_query_the_message_once_per_claim(): void
    {
        foreach (range(1, 3) as $i) {
            $this->filedClaim($this->message(['claim_token' => Str::random(40)], ['name' => 'Hall '.$i]));
        }
        $this->login($this->admin());

        \DB::enableQueryLog();
        $this->get(route('entity-claims.index'))->assertOk();
        $queries = collect(\DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `outreach_messages`'))->count();
        \DB::disableQueryLog();

        $this->assertSame(1, $queries);
    }

    #[Test]
    public function approving_marks_the_message_claimed_and_releases_the_hold(): void
    {
        $message = $this->message(['status' => OutreachMessage::STATUS_REPLIED]);
        $claim = $this->filedClaim($message);
        $this->assertTrue((bool) Contact::findOrFail($message->contact_id)->auto_mail_hold);
        $this->login($this->admin());

        $this->post(route('entity-claims.approve', $claim))->assertRedirect(route('entity-claims.index'));

        $this->assertSame(EntityClaim::STATUS_APPROVED, $claim->fresh()->status);
        $this->assertSame(OutreachMessage::STATUS_CLAIMED, $message->fresh()->status);
        $this->assertFalse((bool) Contact::findOrFail($message->contact_id)->auto_mail_hold);
    }

    #[Test]
    public function denying_leaves_the_message_replied_and_the_hold_on(): void
    {
        $message = $this->message(['status' => OutreachMessage::STATUS_REPLIED]);
        $claim = $this->filedClaim($message);
        $this->login($this->admin());

        $this->post(route('entity-claims.deny', $claim))->assertRedirect(route('entity-claims.index'));

        $this->assertSame(EntityClaim::STATUS_DENIED, $claim->fresh()->status);
        $this->assertSame(OutreachMessage::STATUS_REPLIED, $message->fresh()->status);
        $this->assertTrue((bool) Contact::findOrFail($message->contact_id)->auto_mail_hold);
    }

    #[Test]
    public function approving_a_claim_without_an_outreach_message_still_works(): void
    {
        $entity = Entity::factory()->create();
        $claimant = $this->user();
        $claim = EntityClaim::create([
            'entity_id' => $entity->id,
            'user_id' => $claimant->id,
            'message' => 'I book every show at this venue and run its Instagram.',
        ]);
        $this->login($this->admin());

        $this->post(route('entity-claims.approve', $claim))->assertRedirect(route('entity-claims.index'));

        $this->assertSame(EntityClaim::STATUS_APPROVED, $claim->fresh()->status);
        $this->assertTrue($entity->fresh()->isOwnedBy($claimant));
    }

    #[Test]
    public function prepared_message_contains_a_working_claim_url(): void
    {
        $entity = Entity::factory()->create([
            'name' => 'Prepared Hall',
            'entity_status_id' => EntityStatus::ACTIVE,
        ]);
        $entity->syncOwners([]);
        $entity->contacts()->attach(Contact::create(['name' => 'Booking', 'email' => 'booking@prepared.test']));
        $marker = '[claim link abcDEF123456]';

        $this->login($this->admin());
        $this->post(route('outreach.messages.store', ['entity' => $entity->slug]), [
            'channel' => 'email',
            'address' => 'booking@prepared.test',
            'subject' => 'Your page on Arcane City',
            'body' => "Hi,\nclaim it here: ".$marker."\nThanks",
            'claim_marker' => $marker,
            'include_claim_link' => '1',
        ])->assertSessionHasNoErrors();

        $stored = OutreachMessage::where('entity_id', $entity->id)->sole();
        $this->assertSame(1, preg_match('#/claim/[A-Za-z0-9]{40}#', $stored->body, $m));

        // the draft shows the link and when it stops working
        $this->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertOk()
            ->assertSee('Claim link')
            ->assertSee($stored->claim_expires_at->format('j M Y'));

        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        $this->get($m[0])->assertOk()->assertSee('Claim Prepared Hall on Arcane City');
    }

    /**
     * @param array<int, string> $pages
     *
     * @return array<int, string>
     */
    private function pagesSayingEntity(array $pages): array
    {
        $said = [];
        foreach ($pages as $page) {
            $response = $this->get($page);
            $this->assertSame(200, $response->getStatusCode(), $page);

            $document = new \DOMDocument();
            @$document->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $nodes = $xpath->query('//title/text() | //body//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::template) and not(ancestor::noscript)] | //body//@title | //body//@aria-label | //body//@placeholder | //body//@alt');
            foreach ($nodes as $node) {
                if (preg_match('/\bentit(y|ies)\b/i', (string) $node->nodeValue)) {
                    $said[] = $page.': '.mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) $node->nodeValue)), 0, 120);
                }
            }
        }

        return $said;
    }
}
