<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A card-size variant that keeps the photo's own shape (#2512).
 *
 * Cards showed the thumbnail, which is a square crop, so a portrait flyer lost
 * its top and bottom. `card` is a WebP no longer than 600px on its longest
 * side, uncropped, or the main image's own path when that is already no
 * bigger. Null means not generated yet: Photo::getStorageCard() falls back to
 * the hero variant, and photos:generate-variants --cards fills it in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->string('card')->nullable()->after('large');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('card');
        });
    }
};
