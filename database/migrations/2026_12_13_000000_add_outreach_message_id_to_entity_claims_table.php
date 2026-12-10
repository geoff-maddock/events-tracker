<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A claim filed through an outreach claim link points at the message that
 * carried the link. Deleting the message keeps the claim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entity_claims', function (Blueprint $table) {
            $table->unsignedInteger('outreach_message_id')->nullable()->after('evidence_url');
            $table->foreign('outreach_message_id')->references('id')->on('outreach_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('entity_claims', function (Blueprint $table) {
            $table->dropForeign(['outreach_message_id']);
            $table->dropColumn('outreach_message_id');
        });
    }
};
