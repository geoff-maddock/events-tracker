<?php

namespace Tests\Feature\Console;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Profile;
use App\Models\Series;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * instagram:clean-handles fixes saved links and @names, and lists what it
 * can't fix (#2600).
 */
class CleanInstagramHandlesCommandTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Entity $url;

    private Entity $unlisted;

    private Entity $address;

    private Entity $clean;

    private Series $series;

    private Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->url = Entity::factory()->create(['slug' => 'zz-url', 'instagram_username' => 'https://www.instagram.com/zzurl/']);
        $this->unlisted = Entity::factory()->create(['slug' => 'zz-unlisted', 'instagram_username' => '@zzunlisted', 'entity_status_id' => EntityStatus::UNLISTED]);
        $this->address = Entity::factory()->create(['slug' => 'zz-address', 'instagram_username' => '412 Main St']);
        $this->clean = Entity::factory()->create(['slug' => 'zz-clean', 'instagram_username' => 'zzclean']);
        $this->series = Series::factory()->create(['instagram_username' => 'zzseries/']);

        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        Profile::where('user_id', $user->id)->delete();
        $this->profile = new Profile();
        $this->profile->user_id = $user->id;
        $this->profile->save();
        DB::table('profiles')->where('id', $this->profile->id)->update(['instagram_username' => '']);
    }

    /**
     * @return array<string, ?string>
     */
    private function saved(): array
    {
        return [
            'url' => Entity::withUnlisted()->whereKey($this->url->id)->value('instagram_username'),
            'unlisted' => Entity::withUnlisted()->whereKey($this->unlisted->id)->value('instagram_username'),
            'address' => Entity::withUnlisted()->whereKey($this->address->id)->value('instagram_username'),
            'clean' => Entity::withUnlisted()->whereKey($this->clean->id)->value('instagram_username'),
            'series' => Series::whereKey($this->series->id)->value('instagram_username'),
            'profile' => Profile::whereKey($this->profile->id)->value('instagram_username'),
        ];
    }

    public function test_a_dry_run_lists_the_changes_and_saves_nothing(): void
    {
        $before = $this->saved();

        $this->artisan('instagram:clean-handles', ['--dry-run' => true])
            ->expectsOutputToContain('Would fix 4 handle(s).')
            ->expectsOutputToContain('412 Main St')
            ->assertSuccessful();

        $this->assertSame($before, $this->saved());
    }

    public function test_it_fixes_the_handles_and_leaves_what_it_cannot_fix(): void
    {
        $updatedAt = Entity::withUnlisted()->whereKey($this->url->id)->value('updated_at');

        $this->artisan('instagram:clean-handles')
            ->expectsOutputToContain('Fixed 4 handle(s).')
            ->expectsOutputToContain('correct these by hand')
            ->assertSuccessful();

        $this->assertSame([
            'url' => 'zzurl',
            'unlisted' => 'zzunlisted',
            'address' => '412 Main St',
            'clean' => 'zzclean',
            'series' => 'zzseries',
            'profile' => null,
        ], $this->saved());
        $this->assertEquals($updatedAt, Entity::withUnlisted()->whereKey($this->url->id)->value('updated_at'));

        $this->artisan('instagram:clean-handles')
            ->expectsOutputToContain('Fixed 0 handle(s).')
            ->assertSuccessful();
    }
}
