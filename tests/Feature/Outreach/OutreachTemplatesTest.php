<?php

namespace Tests\Feature\Outreach;

use App\Models\OutreachTemplate;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OutreachTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $user->assignGroup('admin');

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Intro',
            'channel' => 'email',
            'subject' => 'Your page on Arcane City',
            'body' => 'Hi {{name}}, your page is {{url}}. {{sender_name}}',
            'is_follow_up' => '0',
            'sort' => 5,
        ], $overrides);
    }

    #[Test]
    public function migration_seeds_four_templates(): void
    {
        $names = OutreachTemplate::query()->pluck('name')->all();

        $this->assertEqualsCanonicalizing([
            'First contact — email',
            'Follow-up — email',
            'First contact — Instagram',
            'Follow-up — Instagram',
        ], $names);

        foreach (OutreachTemplate::all() as $template) {
            $this->assertStringContainsString('{{name}}', $template->body);
            $this->assertStringContainsString('{{url}}', $template->body);
            $this->assertSame([], OutreachTemplate::unknownPlaceholders($template->subject.' '.$template->body));
            if ($template->channel === 'instagram') {
                $this->assertNull($template->subject);
                $this->assertLessThan(600, mb_strlen($template->body));
            }
            if (! $template->is_follow_up) {
                $this->assertStringContainsString('{{claim_link}}', $template->body);
            }
        }
    }

    #[Test]
    public function unknown_placeholders_are_listed_once_in_order(): void
    {
        $this->assertSame(
            ['foo', 'bar'],
            OutreachTemplate::unknownPlaceholders('{{ foo }} {{name}} {{bar}} {{foo}}')
        );
    }

    #[Test]
    public function unknown_placeholder_is_a_validation_error(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('outreach.templates.store'), $this->payload([
            'body' => 'Hi {{name}} {{ nope }}',
        ]));

        $response->assertSessionHasErrors('body');
        $this->assertStringContainsString('Unknown placeholder: {{nope}}', session('errors')->first('body'));
        $this->assertSame(0, OutreachTemplate::where('name', 'Intro')->count());
    }

    #[Test]
    public function email_template_needs_a_subject_and_instagram_must_not_have_one(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('outreach.templates.store'), $this->payload(['subject' => '']))
            ->assertSessionHasErrors('subject');

        $this->actingAs($admin)->post(route('outreach.templates.store'), $this->payload(['channel' => 'instagram']))
            ->assertSessionHasErrors('subject');

        $this->actingAs($admin)->post(route('outreach.templates.store'), $this->payload(['channel' => 'instagram', 'subject' => null]))
            ->assertSessionDoesntHaveErrors();

        $this->assertNull(OutreachTemplate::where('name', 'Intro')->first()->subject);
    }

    #[Test]
    public function admin_can_create_edit_delete(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('outreach.templates.index'))
            ->assertOk()->assertSee('First contact — email');
        $this->actingAs($admin)->get(route('outreach.templates.create'))
            ->assertOk()->assertSee('{{claim_link}}', false);

        $this->actingAs($admin)->post(route('outreach.templates.store'), $this->payload(['is_follow_up' => '1']))
            ->assertRedirect(route('outreach.templates.index'));

        $template = OutreachTemplate::where('name', 'Intro')->firstOrFail();
        $this->assertTrue($template->is_follow_up);
        $this->assertSame(5, $template->sort);

        $this->actingAs($admin)->get(route('outreach.templates.edit', ['template' => $template->id]))
            ->assertOk()->assertSee('Intro');

        $this->actingAs($admin)->put(route('outreach.templates.update', ['template' => $template->id]), $this->payload([
            'name' => 'Intro v2',
            'is_follow_up' => '0',
        ]))->assertRedirect(route('outreach.templates.index'));

        $template->refresh();
        $this->assertSame('Intro v2', $template->name);
        $this->assertFalse($template->is_follow_up);

        $this->actingAs($admin)->delete(route('outreach.templates.destroy', ['template' => $template->id]))
            ->assertRedirect(route('outreach.templates.index'));
        $this->assertNull(OutreachTemplate::find($template->id));
    }

    #[Test]
    public function non_admin_gets_403(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $template = OutreachTemplate::first();

        $this->actingAs($user)->get(route('outreach.templates.index'))->assertForbidden();
        $this->actingAs($user)->get(route('outreach.templates.create'))->assertForbidden();
        $this->actingAs($user)->post(route('outreach.templates.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->delete(route('outreach.templates.destroy', ['template' => $template->id]))->assertForbidden();
        $this->assertNotNull(OutreachTemplate::find($template->id));
    }

    #[Test]
    public function guest_is_sent_to_login(): void
    {
        $this->get(route('outreach.templates.index'))->assertRedirect(route('login'));
        $this->post(route('outreach.templates.store'), $this->payload())->assertRedirect(route('login'));
        $this->assertSame(0, OutreachTemplate::where('name', 'Intro')->count());
    }

    #[Test]
    public function non_admin_cannot_edit_or_update(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $template = OutreachTemplate::first();
        $name = $template->name;

        $this->actingAs($user)->get(route('outreach.templates.edit', ['template' => $template->id]))->assertForbidden();
        $this->actingAs($user)->put(route('outreach.templates.update', ['template' => $template->id]), $this->payload())->assertForbidden();
        $this->assertSame($name, $template->fresh()->name);
    }

    #[Test]
    public function channel_outside_the_list_fails_validation(): void
    {
        $this->actingAs($this->admin())
            ->post(route('outreach.templates.store'), $this->payload(['channel' => 'sms']))
            ->assertSessionHasErrors('channel');
        $this->assertSame(0, OutreachTemplate::where('name', 'Intro')->count());
    }
}
