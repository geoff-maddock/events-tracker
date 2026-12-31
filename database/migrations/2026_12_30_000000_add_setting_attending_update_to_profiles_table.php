<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user opt-out for the email sent when an event someone said they are going
 * to is moved, cancelled or removed (#2621).
 *
 * On by default, new profiles included: it is only ever about an event the user
 * marked themselves. The exception is a profile with every other email list off,
 * which is what "Unsubscribe from all" leaves, so that choice still holds.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('profiles', 'setting_attending_update')) {
            return;
        }

        Schema::table('profiles', function (Blueprint $table) {
            $table->boolean('setting_attending_update')->default(1)->after('setting_forum_update');
        });

        DB::table('profiles')
            ->where('setting_weekly_update', 0)
            ->where('setting_daily_update', 0)
            ->where('setting_instant_update', 0)
            ->where('setting_forum_update', 0)
            ->update(['setting_attending_update' => 0]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('profiles', 'setting_attending_update')) {
            Schema::table('profiles', function (Blueprint $table) {
                $table->dropColumn('setting_attending_update');
            });
        }
    }
};
