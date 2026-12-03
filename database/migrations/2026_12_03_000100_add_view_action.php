<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "View" action, logged when an admin opens another user's Wrapped
 * (#2507). Activity::log() looks an integer action up with findOrFail(), so
 * the row has to exist; ActionsTableSeeder is never re-run on an existing
 * install.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('actions')) {
            DB::table('actions')->updateOrInsert(
                ['id' => 21],
                [
                    'name' => 'View',
                    'description' => 'Private record viewed by an admin',
                    'order' => 0,
                    'is_active' => 1,
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('actions')) {
            DB::table('actions')->where('id', 21)->where('name', 'View')->delete();
        }
    }
};
