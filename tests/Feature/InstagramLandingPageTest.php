<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Follow;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use App\Services\PendingActions;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The page the Instagram bio link opens (#2580).
 */
class InstagramLandingPageTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const PASSWORD = 'instagram-landing-password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Notification::fake();
    }

    private function entity(string $name, array $attrs = []): Entity
    {
        return Entity::factory()->create(['name' => $name, 'entity_status_id' => EntityStatus::ACTIVE, ...$attrs]);
    }

    private function eventOn(string $start, string $name, array $attrs = []): Event
    {
        return Event::factory()->create([
            'name' => $name,
            'start_at' => $start,
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            ...$attrs,
        ]);
    }

    /** an entity with a recent event, so it is among the picks (#2631) */
    private function pick(string $name): Entity
    {
        $entity = $this->entity($name);
        $this->eventOn(now()->subMonth()->format('Y-m-d H:i:s'), $name.' Past Show')->entities()->syncWithoutDetaching([$entity->id]);

        return $entity;
    }

    private function member(bool $verified = true): User
    {
        return User::factory()->create([
            'user_status_id' => UserStatus::ACTIVE,
            'email_verified_at' => $verified ? now() : null,
            'password' => Hash::make(self::PASSWORD),
        ]);
    }

    /**
     * @param array<int, Entity> $entities
     */
    private function follow(array $entities): TestResponse
    {
        return $this->from('/ig')->post('/ig/follow', ['entities' => array_map(fn (Entity $e) => $e->id, $entities)]);
    }

    private function login(User $user): TestResponse
    {
        $response = $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    private function follows(User $user, Entity $entity): bool
    {
        return Follow::where(['user_id' => $user->id, 'object_type' => 'entity', 'object_id' => $entity->id])->exists();
    }

    #[Test]
    public function it_shows_the_picks_then_today_then_the_weekend(): void
    {
        $this->travelTo(Carbon::parse('2027-01-13 12:00', 'America/New_York')); // a Wednesday
        $this->pick('Zq Pick Hall');
        $this->eventOn('2027-01-13 20:00:00', 'Zq Today Show');
        $this->eventOn('2027-01-14 20:00:00', 'Zq Thursday Show');
        $this->eventOn('2027-01-15 20:00:00', 'Zq Friday Show');
        $this->eventOn('2027-01-17 20:00:00', 'Zq Sunday Show');
        $this->eventOn('2027-01-18 20:00:00', 'Zq Monday Show');
        $this->eventOn('2027-01-15 21:00:00', 'Zq Private Show', ['visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $this->get('/ig')->assertOk()
            ->assertSeeInOrder(['Follow your favorite', 'Zq Pick Hall', 'Zq Today Show', 'This weekend', 'Zq Friday Show', 'Zq Sunday Show'])
            ->assertDontSee('Zq Thursday Show')
            ->assertDontSee('Zq Monday Show')
            ->assertDontSee('Zq Private Show')
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee(route('pages.search'))
            ->assertSee(route('calendar'))
            ->assertSee(route('events.create'));
    }

    /**
     * @return array<string, array{string, string, array<int, string>}>
     */
    public static function weekendDays(): array
    {
        return [
            'Monday, just after midnight' => ['2027-01-11 01:00', 'This weekend', ['2027-01-15', '2027-01-16', '2027-01-17']],
            'Friday' => ['2027-01-15 12:00', 'This weekend', ['2027-01-16', '2027-01-17']],
            'Saturday, just after midnight' => ['2027-01-16 01:00', 'This weekend', ['2027-01-17']],
            'Sunday' => ['2027-01-17 12:00', 'Next weekend', ['2027-01-22', '2027-01-23', '2027-01-24']],
        ];
    }

    /**
     * @param array<int, string> $days
     */
    #[Test]
    #[DataProvider('weekendDays')]
    public function the_weekend_leaves_out_today(string $now, string $label, array $days): void
    {
        $this->travelTo(Carbon::parse($now, 'America/New_York'));

        $response = $this->get('/ig')->assertOk()->assertViewHas('weekendLabel', $label);

        $this->assertSame($days, array_keys($response->viewData('weekendDays')));
        $this->assertSame([substr($now, 0, 10)], array_keys($response->viewData('days')));
    }

    #[Test]
    public function a_busy_day_links_to_the_whole_day(): void
    {
        $this->travelTo(Carbon::parse('2027-01-13 12:00', 'America/New_York'));
        foreach (range(1, 8) as $i) {
            $this->eventOn("2027-01-13 20:0{$i}:00", "Zq Busy {$i}");
        }

        $this->get('/ig')->assertOk()
            ->assertSee('Zq Busy 6')
            ->assertDontSee('Zq Busy 7')
            ->assertSee('/events/by-date/2027/01/13')
            ->assertSee('All 8 events on Wednesday');
    }

    #[Test]
    public function a_guests_picks_are_all_followed_once_they_sign_in(): void
    {
        $picks = [$this->entity('Zq Alpha'), $this->entity('Zq Beta'), $this->entity('Zq Gamma')];
        $user = $this->member();

        $this->follow($picks)->assertRedirect(route('register'));
        $this->assertSame(0, Follow::count());
        $this->get('/register')->assertSee('Sign up to follow Zq Alpha and 2 more');

        $this->login($user)->assertRedirect(url('/ig'));

        foreach ($picks as $entity) {
            $this->assertTrue($this->follows($user, $entity));
        }
    }

    #[Test]
    public function a_new_accounts_picks_wait_for_the_verification_link(): void
    {
        $picks = [$this->entity('Zq Alpha'), $this->entity('Zq Beta')];
        $user = $this->member(verified: false);

        $this->follow($picks);
        $this->login($user);
        $this->assertFalse($this->follows($user, $picks[0]));

        // opened in another browser: nothing left of the first session
        $this->flushSession();
        $this->login($user);
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false));

        $this->assertTrue($this->follows($user, $picks[0]));
        $this->assertTrue($this->follows($user, $picks[1]));
    }

    #[Test]
    public function a_members_picks_are_followed_at_once_and_no_longer_offered(): void
    {
        $picked = $this->pick('Zq Alpha');
        $other = $this->pick('Zq Beta');
        $this->login($user = $this->member());

        $this->follow([$picked])->assertRedirect(url('/ig'));

        $this->assertTrue($this->follows($user, $picked));
        $offered = $this->get('/ig')->assertOk()->viewData('picks')->pluck('id');
        $this->assertNotContains($picked->id, $offered);
        $this->assertContains($other->id, $offered);
    }

    #[Test]
    public function picking_nothing_or_an_unlisted_page_is_refused(): void
    {
        $unlisted = $this->entity('Zq Hidden', ['entity_status_id' => EntityStatus::UNLISTED]);

        $this->follow([])->assertRedirect('/ig')->assertSessionHasErrors('entities');
        $this->follow([$unlisted])->assertRedirect('/ig')->assertSessionHasErrors('entities.0');
        $this->assertNull(session(PendingActions::SESSION_KEY));
        $this->get('/ig')->assertDontSee('Zq Hidden');
    }
}
