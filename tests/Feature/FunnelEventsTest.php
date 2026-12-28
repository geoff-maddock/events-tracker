<?php

namespace Tests\Feature;

use App\Mail\EntityUpdateSummary;
use App\Mail\WeeklyUpdate;
use App\Models\DiscordTarget;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use App\Services\FunnelEvents;
use App\Services\Integrations\Discord\DiscordEmbedBuilder;
use App\Services\Integrations\InstagramCaption;
use App\Services\Signup\SignupFormToken;
use App\Services\Utm;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What Google Analytics is told a visitor did, and where the site's own links
 * say they come from (#2579).
 */
class FunnelEventsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        config(['app.analytics' => 'G-TEST123']);
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create(['user_status_id' => UserStatus::ACTIVE, 'email_verified_at' => now()] + $attributes);
    }

    /** @return list<array{name: string, params: array<string, int|string>}> what the next page sends */
    private function sentByNextPage(): array
    {
        $html = $this->get('/events')->assertOk()->getContent();

        return preg_match('/window\.sendFunnelEvents\(JSON\.parse\(\'(.*?)\'\)\)|window\.sendFunnelEvents\((\[.*?\])\);/', $html, $m)
            ? json_decode($m[2] ?? json_decode('"'.$m[1].'"'), true)
            : [];
    }

    public function test_signing_in_is_sent_once_by_the_next_page(): void
    {
        $user = $this->member(['password' => bcrypt('secret-password')]);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password'])->assertRedirect();

        $this->assertSame([['name' => 'login', 'params' => ['method' => 'password']]], $this->sentByNextPage());
        $this->assertSame([], $this->sentByNextPage());
    }

    public function test_a_failed_sign_in_and_a_visit_to_the_form_are_not_counted(): void
    {
        $user = $this->member();
        $this->get('/login')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);

        $this->assertSame([], $this->sentByNextPage());
    }

    public function test_signing_up_then_verifying(): void
    {
        Validator::extend('captcha', fn () => true);
        Notification::fake();

        $this->post('/register', [
            'name' => 'Funnel Tester',
            'email' => 'funnel-tester@example.com',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'g-recaptcha-response' => 'valid-captcha-token',
            SignupFormToken::FIELD => SignupFormToken::issue(time() - 10),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['sign_up'], array_column($this->sentByNextPage(), 'name'));

        $user = User::where('email', 'funnel-tester@example.com')->sole();
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);
        $this->get($link)->assertRedirect();

        // the sign in that comes with it is not one the member did
        $this->assertSame(['verify'], array_column($this->sentByNextPage(), 'name'));

        $this->get($link);
        $this->assertSame([], $this->sentByNextPage());
    }

    public function test_verifying_a_changed_address_is_not_a_new_member(): void
    {
        $user = $this->member();
        $user->forceFill(['email_verified_at' => null, 'email_change_pending_at' => now()])->save();

        $this->actingAs($user)->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame([], $this->sentByNextPage());
    }

    #[DataProvider('followed')]
    public function test_a_new_follow_is_counted_and_a_repeat_is_not(string $path, string $model, string $type): void
    {
        $id = $model::factory()->create($type === 'series' ? ['visibility_id' => Visibility::VISIBILITY_PUBLIC] : [])->id;
        $this->actingAs($this->member());

        $this->post("/{$path}/{$id}/follow")->assertRedirect();
        $this->assertSame([['name' => 'follow', 'params' => ['object_type' => $type, 'count' => 1]]], $this->sentByNextPage());

        $this->post("/{$path}/{$id}/follow");
        $this->assertSame([], $this->sentByNextPage());
    }

    public static function followed(): array
    {
        return [
            'entity' => ['entities', Entity::class, 'entity'],
            'series' => ['series', Series::class, 'series'],
            'tag' => ['tags', Tag::class, 'tag'],
        ];
    }

    public function test_a_script_that_asks_gets_the_events_with_its_answer(): void
    {
        $event = Event::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $this->actingAs($this->member());

        $response = $this->post("/events/{$event->id}/attend", [], ['X-Requested-With' => 'XMLHttpRequest', FunnelEvents::HEADER => '1'])->assertOk();

        $this->assertSame([['name' => 'attend', 'params' => []]], json_decode((string) $response->headers->get(FunnelEvents::HEADER), true));
        $this->assertSame([], $this->sentByNextPage());
    }

    public function test_a_script_that_does_not_ask_leaves_them_to_the_next_page(): void
    {
        $entity = Entity::factory()->create();
        $this->actingAs($this->member());

        $this->post("/entities/{$entity->id}/follow", [], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertHeaderMissing(FunnelEvents::HEADER);

        $this->assertSame(['follow'], array_column($this->sentByNextPage(), 'name'));
    }

    public function test_picking_what_to_follow_sends_one_event_for_each_kind(): void
    {
        $tags = Tag::factory()->count(3)->create()->pluck('id')->all();
        $entity = Entity::factory()->create();

        $response = $this->actingAs($this->member())
            ->postJson(route('onboarding.store'), ['tags' => $tags, 'entities' => [$entity->id]], [FunnelEvents::HEADER => '1'])
            ->assertOk()->assertJson(['followed' => 4]);

        $this->assertSame([
            ['name' => 'follow', 'params' => ['object_type' => 'entity', 'count' => 1]],
            ['name' => 'follow', 'params' => ['object_type' => 'tag', 'count' => 3]],
        ], json_decode((string) $response->headers->get(FunnelEvents::HEADER), true));
    }

    public function test_a_follow_from_before_signing_in_is_counted_with_the_sign_in(): void
    {
        $user = $this->member(['password' => bcrypt('secret-password')]);
        $entity = Entity::factory()->create();

        $this->get("/sign-in-to/follow/entity/{$entity->id}")->assertRedirect();
        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password'])->assertRedirect();

        $this->assertSame(['login', 'follow'], array_column($this->sentByNextPage(), 'name'));
    }

    public function test_nothing_is_kept_without_analytics(): void
    {
        config(['app.analytics' => '']);
        $entity = Entity::factory()->create();
        $this->actingAs($this->member())->post("/entities/{$entity->id}/follow");

        $this->assertNull(session('funnel_events'));
        $this->get('/events')->assertOk()->assertDontSee('sendFunnelEvents(', false);
    }

    // --- links ---

    public function test_a_digest_link_keeps_its_campaign_through_the_click_tracker(): void
    {
        $user = $this->member();
        $html = html_entity_decode((new WeeklyUpdate(rtrim((string) config('app.url'), '/').'/', 'TestSite', 'admin@test.app', 'noreply@test.app', $user, collect([Event::factory()->create()]), [], []))->render());

        $this->assertSame(1, preg_match('#href="([^"]*/email/click/[^"]*to=%2Fevents%2F[^"]*)"#', $html, $m));
        $target = (string) $this->get($m[1])->assertRedirect()->headers->get('Location');
        $this->assertStringEndsWith('?utm_source=email&utm_medium=email&utm_campaign=digest', $target);
        $this->get($target)->assertOk();
    }

    public function test_a_page_contact_gets_tagged_links_without_the_click_tracker(): void
    {
        $empty = new Collection();
        $html = html_entity_decode((new EntityUpdateSummary(rtrim((string) config('app.url'), '/').'/', 'TestSite', 'admin@test.app', 'noreply@test.app', Entity::factory()->create(), $empty, $empty, $empty, $empty))->render());

        $this->assertStringContainsString('/register?utm_source=email&utm_medium=email&utm_campaign=page"', $html);
        $this->assertStringNotContainsString('/email/click/', $html);
    }

    public function test_social_posts_name_their_channel(): void
    {
        $event = Event::factory()->create();
        $link = '/events/'.$event->slug;

        $this->assertStringContainsString($link.'?utm_source=instagram&', InstagramCaption::forEvent($event));
        $this->assertStringNotContainsString('utm_', InstagramCaption::forEvent($event, tagLink: false));

        $discord = new DiscordEmbedBuilder();
        $target = DiscordTarget::factory()->create();
        $this->assertStringEndsWith($link.'?utm_source=discord&utm_medium=social&utm_campaign=reminder', $discord->forEvent($event, $target, Utm::REMINDER)['embeds'][0]['url']);
        $this->assertStringContainsString($link.'?utm_source=discord&utm_medium=social&utm_campaign=digest)', $discord->forDigest($target, collect([$event]), now(), now()->addWeek())['embeds'][0]['description']);
    }
}
