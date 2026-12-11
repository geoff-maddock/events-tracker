<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a sent outreach message went out: "app" when the Send button mailed it,
 * "manual" when it was sent elsewhere and logged with "I sent it". Older rows
 * stay null. mail_message_id is the Message-ID of a message the app sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outreach_messages', function (Blueprint $table) {
            $table->string('sent_via', 10)->nullable()->after('sent_at');
            $table->string('mail_message_id', 255)->nullable()->after('sent_via');
        });
    }

    public function down(): void
    {
        Schema::table('outreach_messages', function (Blueprint $table) {
            $table->dropColumn(['sent_via', 'mail_message_id']);
        });
    }
};
