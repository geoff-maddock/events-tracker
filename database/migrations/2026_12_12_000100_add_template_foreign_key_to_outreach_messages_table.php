<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Now that the templates table exists, a message's template id points at it.
 * Deleting a template keeps the messages that used it.
 */
return new class extends Migration
{
    public function up(): void
    {
        // the column had no key until now, so clear any id with no template behind it
        DB::table('outreach_messages')
            ->whereNotNull('outreach_template_id')
            ->whereNotIn('outreach_template_id', DB::table('outreach_templates')->select('id'))
            ->update(['outreach_template_id' => null]);

        Schema::table('outreach_messages', function (Blueprint $table) {
            $table->foreign('outreach_template_id')->references('id')->on('outreach_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('outreach_messages', function (Blueprint $table) {
            $table->dropForeign(['outreach_template_id']);
        });
    }
};
