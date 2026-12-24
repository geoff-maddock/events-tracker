<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each Bandcamp address on the site can play (#1645): the ids of its albums
 * and tracks, as embed addresses, with their titles and artwork. Kept here so that
 * playing one asks Bandcamp nothing. See App\Models\BandcampSource.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bandcamp_sources', function (Blueprint $table) {
            $table->id();
            // sha1 of the normalised address, which is too long for a unique index itself
            $table->char('url_hash', 40)->unique();
            $table->text('url');
            $table->json('sources')->nullable();
            $table->string('status', 10);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bandcamp_sources');
    }
};
