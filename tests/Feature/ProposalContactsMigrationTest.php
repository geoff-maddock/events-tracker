<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalContactsMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_only_proposal_contacts_become_public(): void
    {
        $proposal = Contact::create(['name' => 'ZZ a', 'visibility_id' => Visibility::VISIBILITY_PROPOSAL]);
        $private = Contact::create(['name' => 'ZZ b', 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        $unset = Contact::create(['name' => 'ZZ c']);

        (require database_path('migrations/2026_12_28_000000_make_proposal_contacts_public.php'))->up();

        $this->assertSame(Visibility::VISIBILITY_PUBLIC, (int) $proposal->refresh()->visibility_id);
        $this->assertSame(Visibility::VISIBILITY_PRIVATE, (int) $private->refresh()->visibility_id);
        $this->assertNull($unset->refresh()->visibility_id);
    }
}
