<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The 2026_05_12 migration that drops this table is recorded as run on
 * production, yet the table is still there (#2430). No code reads it, so it
 * goes again. Nothing happens where it is already gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('social_facebook_accounts');
    }

    /**
     * Not recreated: the table is unused, and the earlier migration's down() makes it.
     */
    public function down(): void
    {
    }
};
