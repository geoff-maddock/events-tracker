<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The outreach review queue: addresses contact discovery found on an
 * entity's own pages, waiting for an admin to accept or reject. A rejected
 * row stays so the address is not suggested again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_suggestions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('entity_id');
            // stored through EmailSuppression::normalize()
            $table->string('email', 254);
            $table->string('source_url', 2048);
            // mailto, jsonld, cfemail, text or obfuscated
            $table->string('found_via', 16);
            $table->string('snippet')->nullable();
            // pending, accepted or rejected
            $table->string('status', 16)->default('pending');
            $table->boolean('rejected_everywhere')->default(false);
            $table->unsignedInteger('contact_id')->nullable();
            $table->unsignedInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'email']);
            $table->index('email');
            $table->index('status');

            $table->foreign('entity_id')->references('id')->on('entities')->cascadeOnDelete();
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_suggestions');
    }
};
