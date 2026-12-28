<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Views used to be counted per request, which counted crawlers (#2584). They
 * can't be told apart in a daily total, so the old totals are kept in a column
 * of their own and `views` starts again with the views sent by the page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entity_stats_daily', function (Blueprint $table) {
            $table->unsignedInteger('unverified_views')->default(0)->after('views');
        });

        DB::table('entity_stats_daily')->where('views', '>', 0)
            ->update(['unverified_views' => DB::raw('views'), 'views' => 0]);
    }

    public function down(): void
    {
        DB::table('entity_stats_daily')->where('unverified_views', '>', 0)
            ->update(['views' => DB::raw('views + unverified_views')]);

        Schema::table('entity_stats_daily', function (Blueprint $table) {
            $table->dropColumn('unverified_views');
        });
    }
};
