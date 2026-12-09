<?php

namespace Tests\Unit\Models;

use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\OutreachMessage;
use App\Models\OutreachTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OutreachMessageTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    #[Test]
    public function not_draft_scope_leaves_out_drafts(): void
    {
        $entity = Entity::factory()->create();
        OutreachMessage::factory()->create(['entity_id' => $entity->id, 'status' => OutreachMessage::STATUS_DRAFT]);
        OutreachMessage::factory()->create(['entity_id' => $entity->id, 'status' => OutreachMessage::STATUS_SENT]);

        $this->assertSame(1, OutreachMessage::notDraft()->count());
    }

    #[Test]
    public function entity_outreach_for_creates_once(): void
    {
        $entity = Entity::factory()->create();

        $first = EntityOutreach::for($entity);
        $second = EntityOutreach::for($entity);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, EntityOutreach::where('entity_id', $entity->id)->count());
        $this->assertTrue($entity->outreach->is($first));
    }

    #[Test]
    public function deleting_an_entity_removes_its_messages(): void
    {
        $entity = Entity::factory()->create();
        OutreachMessage::factory()->create(['entity_id' => $entity->id]);
        EntityOutreach::for($entity);
        $this->assertSame(1, $entity->outreachMessages()->count());

        $entity->delete();

        $this->assertSame(0, OutreachMessage::count());
        $this->assertSame(0, EntityOutreach::count());
    }

    #[Test]
    public function deleting_a_template_nulls_the_messages_template_id(): void
    {
        $template = OutreachTemplate::first();
        $message = OutreachMessage::factory()->create(['outreach_template_id' => $template->id]);

        $this->assertTrue($message->template->is($template));

        $template->delete();

        $this->assertNull($message->fresh()->outreach_template_id);
    }
}
