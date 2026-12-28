<?php

namespace Tests\Feature\Outreach;

use App\Mail\EntityOutreachAdminSummary;
use App\Models\Contact;
use App\Models\Entity;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use App\Services\EntitySummaryResult;
use App\Services\EntityUpdateSummarySender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AutoMailHoldTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Mail::fake();
    }

    private function contact(Entity $entity, string $email, bool $held): Contact
    {
        $contact = Contact::create(['name' => $entity->name, 'email' => $email, 'type' => 'Email']);
        if ($held) {
            $contact->auto_mail_hold = true;
            $contact->save();
        }
        $entity->contacts()->attach($contact->id);

        return $contact;
    }

    #[Test]
    public function notify_entities_dry_run_leaves_out_a_held_contact(): void
    {
        $this->contact(Entity::factory()->create(['name' => 'Held Hall']), 'held@hall.test', true);
        $this->contact(Entity::factory()->create(['name' => 'Normal Hall']), 'normal@hall.test', false);

        $this->artisan('notifyEntities', ['--dry-run' => true, '--skip-activity-check' => true])
            ->expectsOutputToContain('normal@hall.test')
            ->doesntExpectOutputToContain('held@hall.test')
            ->assertExitCode(0);
    }

    #[Test]
    public function notify_entities_leaves_out_a_held_contact_beside_a_normal_one(): void
    {
        $entity = Entity::factory()->create(['name' => 'Two Contacts']);
        $this->contact($entity, 'held@two.test', true);
        $this->contact($entity, 'normal@two.test', false);

        $this->artisan('notifyEntities', ['--dry-run' => true, '--skip-activity-check' => true, '--single' => $entity->slug])
            ->expectsOutputToContain('normal@two.test')
            ->doesntExpectOutputToContain('held@two.test')
            ->assertExitCode(0);
    }

    #[Test]
    public function a_page_whose_only_email_contact_is_held_is_not_on_the_instagram_only_list(): void
    {
        config()->set('app.admin', 'admin@example.com');
        $held = Entity::factory()->create(['name' => 'Held Gram', 'instagram_username' => 'heldgram']);
        $this->contact($held, 'held@gram.test', true);
        $plain = Entity::factory()->create(['name' => 'Plain Gram', 'instagram_username' => 'plaingram']);

        $this->artisan('notifyEntities', ['--skip-activity-check' => true])->assertExitCode(0);

        Mail::assertSent(EntityOutreachAdminSummary::class, function (EntityOutreachAdminSummary $mail) use ($held, $plain) {
            $ids = $mail->instagramEntities->pluck('id');

            return $ids->contains($plain->id) && !$ids->contains($held->id);
        });
        Mail::assertNotSent(\App\Mail\EntityReminder::class, fn ($mail) => $mail->hasTo('held@gram.test'));
    }

    #[Test]
    public function update_summary_reports_no_contact_when_the_only_one_is_held(): void
    {
        $entity = Entity::factory()->create();
        $this->contact($entity, 'held@summary.test', true);

        $result = app(EntityUpdateSummarySender::class)->send($entity);

        $this->assertSame(EntitySummaryResult::NO_CONTACT, $result->outcome);
        Mail::assertNothingSent();
    }

    #[Test]
    public function the_contact_form_cannot_set_the_hold(): void
    {
        $admin = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $admin->assignGroup('admin');
        $entity = Entity::factory()->create();
        $contact = $this->contact($entity, 'held@form.test', true);

        $this->actingAs($admin)->post('/entities/'.$entity->slug.'/contacts/'.$contact->id.'/update', [
            'name' => 'Booking desk',
            'type' => 'Email',
            'visibility_id' => Visibility::where('name', 'Public')->value('id'),
            'email' => 'held@form.test',
            'auto_mail_hold' => '0',
        ])->assertRedirect();

        $contact->refresh();
        $this->assertSame('Booking desk', $contact->name);
        $this->assertTrue($contact->auto_mail_hold);
    }

    #[Test]
    public function auto_mail_hold_is_not_mass_assignable(): void
    {
        $this->assertNotContains('auto_mail_hold', (new Contact())->getFillable());
    }

    #[Test]
    public function the_api_contact_payload_has_no_hold(): void
    {
        $entity = Entity::factory()->create(['entity_status_id' => \App\Models\EntityStatus::ACTIVE]);
        // public, so a member who can't edit the entity is given it
        $this->contact($entity, 'held@api.test', true)->update(['visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $token = User::factory()->create(['user_status_id' => UserStatus::ACTIVE])->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/entities/'.$entity->slug.'/contacts')->assertOk();

        $this->assertSame('held@api.test', $response->json('0.email'));
        $this->assertArrayNotHasKey('auto_mail_hold', $response->json('0'));
    }
}
