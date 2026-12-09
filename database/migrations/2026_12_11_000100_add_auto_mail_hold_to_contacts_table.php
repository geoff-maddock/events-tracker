<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A contact accepted from outreach discovery gets no automatic mail
 * (reminders, update summaries) until its owner has engaged. Set by the
 * review queue only; not mass assignable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->boolean('auto_mail_hold')->default(false)->after('visibility_id');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('auto_mail_hold');
        });
    }
};
