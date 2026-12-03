<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user's year in review (#2507): what was computed for them and whether
 * they have watched or dismissed it. One row per user and year, written the
 * first time the Wrapped is opened or the prompt is dismissed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_wrapped', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedSmallInteger('year');
            // null until the Wrapped is first opened: a dismissed prompt has a row and no payload
            $table->json('payload')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'year']);
            $table->index('year');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_wrapped');
    }
};
