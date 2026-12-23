<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The player docked to the bottom of the page (#2607), behind PLAYER_BAR_ENABLED.
 */
class PlayerBarTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** @return array<string, mixed>|null */
    private function settings(string $html): ?array
    {
        if (!preg_match('/<meta name="player" content="([^"]*)"/', $html, $found)) {
            return null;
        }

        return json_decode(html_entity_decode($found[1], ENT_QUOTES), true);
    }

    public function testOffByDefault(): void
    {
        $this->assertFalse(config('player.bar'));
        $this->assertNull($this->settings((string) $this->get('/about')->assertOk()->getContent()));
        $this->get('/player')->assertOk()->assertViewIs('player.show-tw');
    }

    public function testPagesCarryTheSettingsWhenOn(): void
    {
        config(['player.bar' => true]);

        $settings = $this->settings((string) $this->get('/about')->assertOk()->getContent());

        $this->assertSame('dock', $settings['mode'] ?? null);
        $this->assertNull($settings['user']);
        $this->assertSame(route('player.queue'), $settings['queueUrl']);
    }

    public function testSettingsSayWhoIsSignedIn(): void
    {
        config(['player.bar' => true]);
        $user = User::factory()->create(['user_status_id' => 1]);

        $settings = $this->settings((string) $this->actingAs($user)->get('/about')->getContent());

        $this->assertSame($user->id, $settings['user'] ?? null);
    }

    public function testTheWindowOpensWithTheListInItsAddress(): void
    {
        config(['player.bar' => true]);

        $response = $this->get('/player?source=upcoming&filters[tag]="><script>x')->assertOk()->assertViewIs('player.window-tw');
        $settings = $this->settings((string) $response->getContent());

        $this->assertSame('window', $settings['mode'] ?? null);
        parse_str($settings['query'], $query);
        $this->assertSame('upcoming', $query['source']);
        $response->assertDontSee('"><script>x', false);
    }
}
