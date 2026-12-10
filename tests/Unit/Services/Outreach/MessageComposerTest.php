<?php

namespace Tests\Unit\Services\Outreach;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Outreach\MessageComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MessageComposerTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private MessageComposer $composer;

    public function setUp(): void
    {
        parent::setUp();
        $this->composer = new MessageComposer();
    }

    private function entity(array $attrs = []): Entity
    {
        return Entity::factory()->create(array_merge([
            'name' => 'Spirit Hall',
            'entity_status_id' => EntityStatus::ACTIVE,
            'instagram_username' => null,
        ], $attrs));
    }

    private function sender(): User
    {
        return User::factory()->create(['name' => 'Geoff', 'user_status_id' => UserStatus::ACTIVE]);
    }

    #[Test]
    public function replaces_all_placeholders_in_one_pass(): void
    {
        $entity = $this->entity(['name' => 'Hall {{claim_link}}']);
        $contact = Contact::create(['name' => 'Booker', 'email' => 'book@example.test']);

        $text = 'Hi {{contact_name}} at {{name}}: {{url}} / {{claim_link}} — {{sender_name}}';
        $out = $this->composer->render($text, $entity, $this->sender(), $contact, 'https://example.test/claim/abc');

        $this->assertSame(
            'Hi Booker at Hall {{claim_link}}: '.route('entities.show', $entity).' / https://example.test/claim/abc — Geoff',
            $out
        );

        // no contact: the page's name; no claim link: nothing
        $this->assertSame('Hi Hall {{claim_link}}, ', $this->composer->render('Hi {{contact_name}}, {{claim_link}}', $entity, $this->sender()));
    }

    #[Test]
    public function spaced_placeholders_work(): void
    {
        $entity = $this->entity();

        $this->assertSame('Spirit Hall from Geoff', $this->composer->render('{{ name }} from {{ sender_name }}', $entity, $this->sender()));
    }

    /** @return array<string, array{0: string, 1: string|null}> */
    public static function handles(): array
    {
        return [
            'at sign' => ['@spiritpgh', 'spiritpgh'],
            'full url' => ['https://www.instagram.com/spiritpgh/', 'spiritpgh'],
            'bare host with query' => ['instagram.com/spiritpgh?igsh=abc', 'spiritpgh'],
            'spaces' => [' spiritpgh ', 'spiritpgh'],
            'empty' => ['', null],
            'only at' => ['@', null],
            'url with no handle' => ['https://instagram.com/', null],
            'not a handle' => ['bad handle!', null],
        ];
    }

    #[Test]
    #[DataProvider('handles')]
    public function instagram_handle_cleaning(string $raw, ?string $expected): void
    {
        $this->assertSame($expected, $this->composer->instagramHandle($raw));
    }

    #[Test]
    public function mailto_encodes_specials(): void
    {
        $subject = 'R&B #1 100%';
        $body = "Hi there,\nyour page 🎶 is up.\n\nThanks";

        $mailto = $this->composer->mailto('book@example.test', $subject, $body);

        $this->assertStringStartsWith('mailto:book@example.test?subject=', $mailto);
        $this->assertStringContainsString('%26', $mailto);
        $this->assertStringContainsString('%23', $mailto);
        $this->assertStringContainsString('%25', $mailto);
        $this->assertStringContainsString('%0D%0A', $mailto);
        $this->assertStringNotContainsString(' ', $mailto);

        $query = substr($mailto, strpos($mailto, '?') + 1);
        [$subjectPart, $bodyPart] = explode('&', $query);
        $this->assertSame('subject='.rawurlencode($subject), $subjectPart);
        $this->assertSame($subject, rawurldecode(substr($subjectPart, strlen('subject='))));
        $this->assertSame(str_replace("\n", "\r\n", $body), rawurldecode(substr($bodyPart, strlen('body='))));
    }

    #[Test]
    public function mailto_too_long_past_1900(): void
    {
        $this->assertSame(1900, config('outreach.mailto_max_length'));
        $this->assertFalse($this->composer->mailtoTooLong(str_repeat('a', 1900)));
        $this->assertTrue($this->composer->mailtoTooLong(str_repeat('a', 1901)));

        $long = $this->composer->mailto('book@example.test', 'Hi', str_repeat('word ', 400));
        $this->assertTrue($this->composer->mailtoTooLong($long));
    }

    #[Test]
    public function instagram_url_is_the_direct_message_link(): void
    {
        $this->assertSame('https://ig.me/m/spiritpgh', $this->composer->instagramUrl('spiritpgh'));
    }

    #[Test]
    public function channels_lists_email_contacts_then_instagram_and_omits_an_unusable_handle(): void
    {
        $entity = $this->entity(['instagram_username' => 'https://www.instagram.com/spiritpgh/']);
        $first = Contact::create(['name' => 'Booking', 'email' => ' booking@example.test ']);
        $noEmail = Contact::create(['name' => 'Phone only', 'phone' => '555-1234']);
        $second = Contact::create(['name' => 'Owner', 'email' => 'owner@example.test']);
        $two = Contact::create(['name' => 'Two in one', 'email' => 'a@x.test,b@y.test']);
        $entity->contacts()->attach([$first->id, $noEmail->id, $second->id, $two->id]);

        $channels = $this->composer->channels($entity->fresh());

        $this->assertSame(
            [
                ['email', 'booking@example.test', $first->id],
                ['email', 'owner@example.test', $second->id],
                ['instagram', 'spiritpgh', null],
            ],
            array_map(fn ($c) => [$c['channel'], $c['address'], $c['contact_id']], $channels)
        );
        foreach ($channels as $channel) {
            $this->assertNotSame('', $channel['label']);
        }

        $bad = $this->entity(['name' => 'Other', 'instagram_username' => 'bad handle!']);
        $this->assertSame([], $this->composer->channels($bad));
    }

    #[Test]
    public function claim_url_is_empty_until_the_claim_route_exists(): void
    {
        $this->assertSame('', $this->composer->claimUrl('abc'));

        // registered on this test's own application only
        Route::get('claim/{token}', fn () => 'ok')->name('outreach.claim.show');
        Route::getRoutes()->refreshNameLookups();

        $this->assertSame(url('claim/abc'), $this->composer->claimUrl('abc'));
    }
}
