<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Series;
use App\Models\ClickTrack;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\EventType;
use App\Models\Visibility;
use PHPUnit\Framework\Attributes\Test;

class ClickTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** What the page sends when a ticket link on it is clicked (resources/assets/js/count.js). */
    private function clickFromPage(string $url, array $headers = []): TestResponse
    {
        return $this->post($url, [], $headers + [
            'User-Agent' => 'TestBrowser/1.0',
            'Accept' => 'application/json',
            'Origin' => 'http://localhost',
            'Referer' => 'http://localhost/events',
        ]);
    }

    #[Test]
    public function event_with_ticket_link_tracks_a_click_made_on_a_page()
    {
        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link
        $response = $this->clickFromPage('/go/evt-'.$event->id);

        $response->assertNoContent();

        // Assert click was tracked
        $this->assertDatabaseHas('click_tracks', [
            'event_id' => $event->id,
        ]);
    }

    #[Test]
    public function event_without_ticket_link_redirects_to_event_page()
    {
        // Create an event without a ticket link
        $event = Event::factory()->create([
            'ticket_link' => null,
        ]);

        // Visit the tracking URL
        $response = $this->get('/go/evt-' . $event->id);

        // Assert redirect to event page
        $response->assertRedirect(route('events.show', $event->id));

        // Assert no click was tracked
        $this->assertDatabaseMissing('click_tracks', [
            'event_id' => $event->id,
        ]);
    }

    #[Test]
    public function nonexistent_event_returns_not_found()
    {
        $this->withExceptionHandling();

        // Visit the tracking URL for non-existent event
        $response = $this->get('/go/evt-99999');

        // A tracking link for a missing event is a dead URL, not a redirect
        $response->assertNotFound();

        // Assert no click was tracked
        $this->assertEquals(0, ClickTrack::count());
    }

    #[Test]
    public function series_with_ticket_link_tracks_a_click_made_on_a_page()
    {
        // Create a series with a ticket link
        $series = Series::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link
        $response = $this->clickFromPage('/go/ser-' . $series->id);

        $response->assertNoContent();

        // Assert click was tracked
        $this->assertDatabaseHas('click_tracks', [
            'event_id' => null,
        ]);
    }

    #[Test]
    public function click_tracking_stores_user_agent_and_referrer()
    {
        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link
        $response = $this->clickFromPage('/go/evt-'.$event->id);

        // Assert click was tracked with proper data
        $this->assertDatabaseHas('click_tracks', [
            'event_id' => $event->id,
            'user_agent' => 'TestBrowser/1.0',
            'referrer' => 'http://localhost/events',
        ]);
    }

    #[Test]
    public function click_tracking_attaches_referral_params()
    {
        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Visit the tracking URL
        $response = $this->get('/go/evt-' . $event->id);

        // Get the redirect location
        $redirectUrl = $response->headers->get('Location');

        // Assert referral parameter was added
        $this->assertStringContainsString('ref=', $redirectUrl);
    }

    #[Test]
    public function event_ticket_tracking_link_method_returns_correct_url()
    {
        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Get the tracking link
        $trackingLink = $event->getTicketTrackingLink();

        // Assert it returns the correct URL
        $this->assertEquals(route('clicktrack.event', ['id' => $event->id]), $trackingLink);
    }

    #[Test]
    public function event_without_ticket_link_returns_null_tracking_link()
    {
        // Create an event without a ticket link
        $event = Event::factory()->create([
            'ticket_link' => null,
        ]);

        // Get the tracking link
        $trackingLink = $event->getTicketTrackingLink();

        // Assert it returns null
        $this->assertNull($trackingLink);
    }

    #[Test]
    public function series_ticket_tracking_link_method_returns_correct_url()
    {
        // Create a series with a ticket link
        $series = Series::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Get the tracking link
        $trackingLink = $series->getTicketTrackingLink();

        // Assert it returns the correct URL
        $this->assertEquals(route('clicktrack.series', ['id' => $series->id]), $trackingLink);
    }

    #[Test]
    public function click_tracking_stores_authenticated_user_id()
    {
        // Create a user and authenticate
        $user = User::factory()->create([
            'user_status_id' => UserStatus::ACTIVE,
        ]);
        $this->actingAs($user);

        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link
        $response = $this->clickFromPage('/go/evt-'.$event->id);

        $response->assertNoContent();

        // Assert click was tracked with user_id
        $this->assertDatabaseHas('click_tracks', [
            'event_id' => $event->id,
            'user_id' => $user->id,
        ]);
    }

    #[Test]
    public function click_tracking_stores_null_user_id_for_anonymous_users()
    {
        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link signed out
        $response = $this->clickFromPage('/go/evt-'.$event->id);

        $response->assertNoContent();

        // Assert click was tracked with null user_id
        $this->assertDatabaseHas('click_tracks', [
            'event_id' => $event->id,
            'user_id' => null,
        ]);
    }

    #[Test]
    public function click_tracking_does_not_track_bot_requests()
    {
        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link with a bot user agent
        $response = $this->clickFromPage('/go/evt-' . $event->id, [
            'User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)',
        ]);

        $response->assertNoContent();

        // Assert no click was tracked
        $this->assertEquals(0, ClickTrack::count());
    }

    #[Test]
    public function click_tracking_does_not_track_crawler_requests()
    {
        // Create an event with a ticket link
        $event = Event::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link with a crawler user agent
        $response = $this->clickFromPage('/go/evt-' . $event->id, [
            'User-Agent' => 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
        ]);

        $response->assertNoContent();

        // Assert no click was tracked
        $this->assertEquals(0, ClickTrack::count());
    }

    #[Test]
    public function series_click_tracking_stores_authenticated_user_id()
    {
        // Create a user and authenticate
        $user = User::factory()->create([
            'user_status_id' => UserStatus::ACTIVE,
        ]);
        $this->actingAs($user);

        // Create a series with a ticket link
        $series = Series::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link
        $response = $this->clickFromPage('/go/ser-' . $series->id);

        $response->assertNoContent();

        // Assert click was tracked with user_id
        $this->assertDatabaseHas('click_tracks', [
            'user_id' => $user->id,
        ]);
    }

    #[Test]
    public function series_click_tracking_does_not_track_bot_requests()
    {
        // Create a series with a ticket link
        $series = Series::factory()->create([
            'ticket_link' => 'https://example.com/tickets',
        ]);

        // Click the ticket link with a bot user agent
        $response = $this->clickFromPage('/go/ser-' . $series->id, [
            'User-Agent' => 'facebookexternalhit/1.1',
        ]);

        $response->assertNoContent();

        // Assert no click was tracked
        $this->assertEquals(0, ClickTrack::count());
    }

    #[Test]
    public function event_with_schemeless_ticket_link_redirects_with_https_and_does_not_error()
    {
        // Regression: ticket links stored without a scheme (e.g. "example.com/...")
        // previously raised "Undefined array key 'scheme'" instead of redirecting.
        $event = Event::factory()->create([
            'ticket_link' => 'example.com/tickets?utm=x',
        ]);

        $response = $this->get('/go/evt-'.$event->id);

        $response->assertRedirect();
        $redirectUrl = $response->headers->get('Location');

        $this->assertStringStartsWith('https://example.com/tickets', $redirectUrl);
        $this->assertStringContainsString('utm=x', $redirectUrl);
        $this->assertStringContainsString('ref=', $redirectUrl);
    }

    #[Test]
    public function event_with_protocol_relative_ticket_link_redirects_with_https()
    {
        $event = Event::factory()->create([
            'ticket_link' => '//tickets.example.com/buy',
        ]);

        $response = $this->get('/go/evt-' . $event->id);

        $response->assertRedirect();
        $this->assertStringStartsWith(
            'https://tickets.example.com/buy',
            $response->headers->get('Location')
        );
    }

    #[Test]
    public function following_a_ticket_link_is_not_a_click()
    {
        $event = Event::factory()->create(['ticket_link' => 'https://example.com/tickets']);
        $series = Series::factory()->create(['ticket_link' => 'https://example.com/tickets']);

        // a crawler that looks like a browser: a plain GET, with no cookie or referrer
        foreach (['/go/evt-'.$event->id, '/go/ser-'.$series->id] as $url) {
            $location = $this->withHeaders(['User-Agent' => 'TestBrowser/1.0'])->get($url)
                ->assertRedirect()->headers->get('Location');
            $this->assertStringStartsWith('https://example.com/tickets', $location);
        }
        // one that sends a referrer too
        $this->get('/go/evt-'.$event->id, ['Referer' => 'http://localhost/events'])->assertRedirect();

        $this->assertSame(0, ClickTrack::count());
    }

    #[Test]
    public function a_click_sent_from_elsewhere_is_not_tracked()
    {
        $event = Event::factory()->create(['ticket_link' => 'https://example.com/tickets']);

        $this->post('/go/evt-'.$event->id, [], ['User-Agent' => 'TestBrowser/1.0'])->assertNoContent();
        $this->clickFromPage('/go/evt-'.$event->id, ['Origin' => 'https://elsewhere.example', 'Sec-Fetch-Site' => 'cross-site']);
        $this->assertSame(0, ClickTrack::count());

        // a browser that hides the page's address still says the request is from the same site
        $this->clickFromPage('/go/evt-'.$event->id, ['Origin' => 'null', 'Referer' => '', 'Sec-Fetch-Site' => 'same-origin']);
        $this->assertSame('http://localhost', ClickTrack::sole()->referrer);
        $this->assertNull(ClickTrack::sole()->exclusionReason());
    }

    #[Test]
    public function a_click_without_the_session_token_is_refused()
    {
        // PHPUnit bypasses the CSRF check, so run it as it is outside the tests
        $this->app->bind(VerifyCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->withExceptionHandling();
        $event = Event::factory()->create(['ticket_link' => 'https://example.com/tickets']);
        $entity = Entity::factory()->create();

        $this->clickFromPage('/go/evt-'.$event->id)->assertStatus(419);
        $this->clickFromPage(route('entities.view', $entity))->assertStatus(419);
        // nor does the browser's word that it is the same origin stand in for the token
        $this->clickFromPage('/go/evt-'.$event->id, ['Sec-Fetch-Site' => 'same-origin'])->assertStatus(419);

        $this->assertSame(0, ClickTrack::count());
    }

    #[Test]
    public function there_is_nothing_to_click_without_a_ticket_link()
    {
        $this->withExceptionHandling();

        $this->clickFromPage('/go/evt-'.Event::factory()->create(['ticket_link' => null])->id)->assertNotFound();
        $this->clickFromPage('/go/ser-'.Series::factory()->create(['ticket_link' => null])->id)->assertNotFound();
        $this->clickFromPage('/go/evt-99999')->assertNotFound();
    }
}
