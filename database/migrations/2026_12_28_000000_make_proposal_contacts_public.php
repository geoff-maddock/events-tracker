<?php

use App\Models\Visibility;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Contacts saved as Proposal were meant as Public: they were added with
 * visibility 1, taken for Public. Now that a contact's visibility is applied,
 * they would drop off their pages.
 */
return new class extends Migration {
    public function up(): void
    {
        $ids = DB::table('contacts')->where('visibility_id', Visibility::VISIBILITY_PROPOSAL)->orderBy('id')->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        // the ids are the only record of which contacts this changed
        Log::info('Contacts changed from Proposal to Public: '.$ids->implode(','));

        DB::table('contacts')->whereIn('id', $ids)->update(['visibility_id' => Visibility::VISIBILITY_PUBLIC]);
    }

    public function down(): void
    {
        // which contacts were Proposal is only in the log
    }
};
