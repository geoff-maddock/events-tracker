<?php

namespace Tests\Support;

use App\Models\AudioSource;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Link;
use App\Models\Profile;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * What the browser tests (tests/browser, #2623) find on the site. They look things
 * up by the names given here. Every name is fixed: a random one could be longer than
 * a phone is wide, or read like another.
 */
class BrowserSeeder extends Seeder
{
    /** One account per test that signs in and per try, so that no test sees what another did. */
    private const MEMBERS = ['session', 'add-event', 'attend', 'follow', 'guest-attend', 'guest-follow'];

    /** More than one page of the event list. */
    private const SHOWS = 60;

    public function run(): void
    {
        foreach (self::MEMBERS as $member) {
            foreach ([0, 1] as $try) {
                $user = User::factory()->create(['name' => "Member {$member} {$try}", 'email' => "{$member}-{$try}@example.org"]);
                // past the welcome popup, which covers the first page a new member sees
                Profile::create(['user_id' => $user->id])->forceFill(['onboarding_completed_at' => now()])->save();
            }
        }

        $venue = $this->entity('Browser Hall', 'Venue');
        $promoter = $this->entity('Browser Presents', 'Promoter');
        $tag = Tag::factory()->create(['name' => 'Browsercore', 'slug' => 'browsercore']);

        for ($i = 1; $i <= self::SHOWS; $i++) {
            $this->event(sprintf('Show %02d', $i), $i, $venue, $promoter)->tags()->attach($tag);
        }

        $this->music('SoundCloud Act', 'https://soundcloud.com/browser-act', 'soundcloud',
            'https://w.soundcloud.com/player/?url=https%3A%2F%2Fapi.soundcloud.com%2Fusers%2F1', $venue, $promoter);
        $this->music('Bandcamp Act', 'https://browser-act.bandcamp.com/album/first', 'bandcamp',
            'https://bandcamp.com/EmbeddedPlayer/album=1/size=small/', $venue, $promoter);
    }

    private function entity(string $name, string $role): Entity
    {
        $entity = Entity::factory()->{$role === 'Venue' ? 'venue' : 'promoter'}()->create([
            'name' => $name,
            'slug' => Str::slug($name),
            'short' => "About {$name}",
            'description' => "All about {$name}.",
            'entity_status_id' => EntityStatus::ACTIVE,
            'facebook_username' => null,
            'twitter_username' => null,
            'instagram_username' => null,
        ]);
        $entity->roles()->attach(Role::where('name', $role)->firstOrFail());

        return $entity;
    }

    private function event(string $name, int $days, Entity $venue, Entity $promoter): Event
    {
        $start = now()->addDays($days)->setTime(20, 0);

        return Event::factory()->create([
            'name' => $name,
            'slug' => Str::slug($name),
            'short' => "About {$name}",
            'description' => "All about {$name}.",
            'venue_id' => $venue->id,
            'promoter_id' => $promoter->id,
            'soundcheck_at' => null,
            'door_at' => $start,
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(3),
            'primary_link' => null,
            'ticket_link' => null,
            'created_by' => 1,
            'updated_by' => 1,
        ]);
    }

    /** An event by an act with one link, already looked up: nothing is asked of the provider. */
    private function music(string $act, string $url, string $provider, string $embed, Entity $venue, Entity $promoter): void
    {
        $artist = $this->entity($act, 'Artist');
        $artist->links()->attach(Link::create(['url' => $url, 'text' => $act]));
        AudioSource::record($url, [[
            'provider' => $provider, 'url' => $embed, 'raw' => $embed, 'title' => 'First', 'artist' => $act, 'artwork' => null,
        ]]);

        $this->event("{$act} Live", 90, $venue, $promoter)->entities()->attach($artist);
    }
}
