<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SoundCloud's results are kept beside Bandcamp's (#1645), so the table is named for
 * both. Links that Bandcamp redirects are looked up again on the next run, to be
 * marked as such instead of as failures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('bandcamp_sources', 'audio_sources');

        Schema::table('audio_sources', function (Blueprint $table) {
            $table->string('provider', 10)->default('bandcamp')->after('url');
        });

        DB::table('audio_sources')
            ->where('status', 'failed')
            ->whereBetween('http_status', [300, 399])
            ->update(['next_check_at' => now()]);
    }

    public function down(): void
    {
        DB::table('audio_sources')->where('provider', '<>', 'bandcamp')->delete();

        Schema::table('audio_sources', function (Blueprint $table) {
            $table->dropColumn('provider');
        });

        Schema::rename('audio_sources', 'bandcamp_sources');
    }
};
