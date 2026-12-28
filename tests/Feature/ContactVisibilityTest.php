<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\Event;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A contact is shown by its visibility wherever it is shown: public to
 * everyone, guarded to members, anything else to whoever can edit the entity.
 */
class ContactVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const EMAILS = [
        'public' => 'zz-public@example.com',
        'guarded' => 'zz-guarded@example.com',
        'private' => 'zz-private@example.com',
        'proposal' => 'zz-proposal@example.com',
        'cancelled' => 'zz-cancelled@example.com',
        'unset' => 'zz-unset@example.com',
    ];

    private Entity $entity;

    private User $owner;

    /** @var array<string, Contact> */
    private array $contacts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();

        $this->owner = $this->user();
        $this->entity = Entity::factory()->promoter()->create(['created_by' => $this->owner->id]);

        // private first, so "the first contact" is not the public one
        foreach ([
            'private' => Visibility::VISIBILITY_PRIVATE,
            'proposal' => Visibility::VISIBILITY_PROPOSAL,
            'cancelled' => Visibility::VISIBILITY_CANCELLED,
            'unset' => null,
            'guarded' => Visibility::VISIBILITY_GUARDED,
            'public' => Visibility::VISIBILITY_PUBLIC,
        ] as $key => $visibility) {
            $this->contacts[$key] = Contact::create([
                'name' => 'ZZ '.$key,
                'email' => self::EMAILS[$key],
                'phone' => 'phone-'.$key,
                'visibility_id' => $visibility,
            ]);
            $this->entity->contacts()->attach($this->contacts[$key]->id);
        }
    }

    private function user(?string $group = null): User
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE, 'password' => bcrypt('password')]);
        if ($group) {
            $user->assignGroup($group);
        }

        return $user;
    }

    private function viewer(string $who): ?User
    {
        return match ($who) {
            'guest' => null,
            'member' => $this->user(),
            'owner' => $this->owner,
            default => $this->user($who),
        };
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function viewers(): array
    {
        $all = array_keys(self::EMAILS);

        return [
            'guest' => ['guest', ['public']],
            'another member' => ['member', ['public', 'guarded']],
            'owner' => ['owner', $all],
            'admin' => ['admin', $all],
            'super admin' => ['super_admin', $all],
        ];
    }

    /**
     * @param list<string> $seen
     */
    #[DataProvider('viewers')]
    public function test_entity_page_shows_only_the_contacts_the_viewer_may_see(string $who, array $seen): void
    {
        if ($user = $this->viewer($who)) {
            $this->actingAs($user);
        }

        $response = $this->get(route('entities.show', $this->entity))->assertOk();

        foreach (self::EMAILS as $key => $email) {
            if (in_array($key, $seen, true)) {
                $response->assertSee($email)->assertSee('phone-'.$key);
            } else {
                $response->assertDontSee($email)->assertDontSee('phone-'.$key)->assertDontSee('ZZ '.$key);
            }
        }
    }

    /**
     * @param list<string> $seen
     */
    #[DataProvider('viewers')]
    public function test_contact_page_opens_only_for_who_may_see_it(string $who, array $seen): void
    {
        if ($user = $this->viewer($who)) {
            $this->actingAs($user);
        }

        foreach ($this->contacts as $key => $contact) {
            $response = $this->get(route('entities.contacts.show', [$this->entity, $contact]));

            if (in_array($key, $seen, true)) {
                $response->assertOk()->assertSee(self::EMAILS[$key]);
            } else {
                $response->assertNotFound()->assertDontSee(self::EMAILS[$key]);
            }
        }
    }

    public function test_contact_page_is_not_found_under_another_entity(): void
    {
        $other = Entity::factory()->create(['created_by' => $this->owner->id]);

        foreach ([null, $this->user(), $this->owner] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            $this->get(route('entities.contacts.show', [$other, $this->contacts['public']]))->assertNotFound();
            $this->get(route('entities.contacts.show', [$other, $this->contacts['private']]))->assertNotFound();
        }
    }

    /**
     * @param list<string> $seen
     */
    #[DataProvider('viewers')]
    public function test_api_returns_only_the_contacts_the_viewer_may_see(string $who, array $seen): void
    {
        $user = $this->viewer($who);
        // a real header, not actingAs(), so the sign-in middleware is what sets the user
        $headers = $user ? ['Authorization' => 'Basic '.base64_encode($user->email.':password')] : [];

        $response = $this->getJson('/api/entities/'.$this->entity->slug.'/contacts', $headers);

        if (!$user) {
            $response->assertUnauthorized();

            return;
        }

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            array_map(fn (string $key): string => self::EMAILS[$key], $seen),
            array_column($response->json(), 'email')
        );
    }

    public function test_calendar_files_name_only_a_public_contact_whoever_asks(): void
    {
        $event = Event::factory()->create(['promoter_id' => $this->entity->id]);

        foreach ([null, $this->owner, $this->user('admin')] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            $ics = $this->ics($event);

            $this->assertStringContainsString(self::EMAILS['public'], $ics);
            foreach (['guarded', 'private', 'proposal', 'cancelled', 'unset'] as $key) {
                $this->assertStringNotContainsString(self::EMAILS[$key], $ics);
            }
        }
    }

    public function test_calendar_file_has_no_organizer_without_a_public_contact(): void
    {
        $event = Event::factory()->create(['promoter_id' => $this->entity->id]);
        $this->contacts['public']->delete();

        $this->assertStringNotContainsString('ORGANIZER', $this->ics($event));
    }

    public function test_calendar_file_still_builds_without_a_promoter(): void
    {
        $event = Event::factory()->create(['promoter_id' => null]);

        $this->assertStringContainsString('BEGIN:VEVENT', $this->ics($event));
    }

    /**
     * The file's text with its folded lines joined again.
     */
    private function ics(Event $event): string
    {
        $ics = (string) $this->get('/events/'.$event->slug.'/ical')->assertOk()->getContent();

        return str_replace(["\r\n ", "\n "], '', $ics);
    }

    public function test_entity_page_has_no_contacts_card_when_there_are_none_to_show(): void
    {
        foreach (['public', 'guarded'] as $key) {
            $this->contacts[$key]->delete();
        }

        $url = route('entities.show', $this->entity);

        $this->get($url)->assertOk()->assertDontSee('No contacts yet.')->assertDontSee('bi bi-person" aria-hidden', false);
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee(self::EMAILS['private'])->assertSee('No visibility set');
    }

    public function test_private_contacts_still_receive_the_sites_own_mail(): void
    {
        $this->assertTrue($this->contacts['private']->receivesAutoMail());
        $this->assertContains(self::EMAILS['private'], Contact::query()->receivesAutoMail()->pluck('email'));
    }
}
