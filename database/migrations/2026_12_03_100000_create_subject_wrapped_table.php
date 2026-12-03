<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The year in review of something that isn't a user (#2521): an entity, a
 * tag, a series or the whole site. One row per subject and year, written the
 * first time that Wrapped is opened. Unlike user_wrapped it carries nothing
 * about who watched it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subject_wrapped', function (Blueprint $table) {
            $table->increments('id');
            // entity, tag, series or site; the site's subject_id is 0, so the unique index holds for it too
            $table->string('subject_type', 16);
            $table->unsignedInteger('subject_id')->default(0);
            $table->unsignedSmallInteger('year');
            $table->json('payload')->nullable();
            $table->timestamp('generated_at')->nullable();
            // set when an owner makes an entity's or a series' Wrapped public; tag and site ones always are
            $table->timestamp('public_at')->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_wrapped');
    }
};
