<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-entity outreach state: when contact discovery last ran and what it
 * found, and whether the entity asked not to be contacted. One row per
 * entity, created the first time it is needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_outreach', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('entity_id')->unique();
            $table->timestamp('discovery_checked_at')->nullable();
            // found, none, blocked, error or no_links
            $table->string('discovery_status', 16)->nullable();
            $table->string('discovery_detail')->nullable();
            $table->timestamp('do_not_contact_at')->nullable();
            $table->string('do_not_contact_note')->nullable();
            $table->timestamps();

            $table->foreign('entity_id')->references('id')->on('entities')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_outreach');
    }
};
