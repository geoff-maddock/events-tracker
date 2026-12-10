<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The outreach log: one row per message prepared for an entity, with the
 * text as it was prepared and what became of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_messages', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('entity_id');
            // email or instagram
            $table->string('channel', 16);
            $table->string('address');
            $table->unsignedInteger('contact_id')->nullable();
            // the templates table comes later, so no foreign key yet
            $table->unsignedBigInteger('outreach_template_id')->nullable();
            $table->string('subject')->nullable();
            $table->text('body');
            // draft, sent, replied, claimed, updated, declined or no_response
            $table->string('status', 16)->default('draft');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('follow_up_of_id')->nullable();
            $table->string('claim_token', 40)->nullable()->unique();
            $table->timestamp('claim_expires_at')->nullable();
            $table->timestamp('claim_used_at')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['entity_id', 'status']);
            $table->index(['status', 'sent_at']);

            $table->foreign('entity_id')->references('id')->on('entities')->cascadeOnDelete();
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('follow_up_of_id')->references('id')->on('outreach_messages')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_messages');
    }
};
