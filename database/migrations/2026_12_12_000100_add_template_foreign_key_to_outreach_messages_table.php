<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Now that the templates table exists, a message's template id points at it.
 * Deleting a template keeps the messages that used it.
 */
return new class extends Migration
{
    public function up(): void
    {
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
