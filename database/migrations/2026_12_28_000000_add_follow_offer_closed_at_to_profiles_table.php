<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a member answered the second, last offer of things to follow (#2602):
     * the picker shown again after they dismissed it, or the follow card on an
     * event they just added. Once set, neither is offered again.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->timestamp('follow_offer_closed_at')->nullable()->after('onboarding_dismissed_at');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('follow_offer_closed_at');
        });
    }
};
