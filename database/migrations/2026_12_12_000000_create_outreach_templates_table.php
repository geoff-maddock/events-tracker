<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editable message templates for outreach, with the four a fresh install
 * starts from. The seed rows are content: the admin edits them afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // email or instagram
            $table->string('channel', 16);
            $table->string('subject', 150)->nullable();
            $table->text('body');
            $table->boolean('is_follow_up')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['channel', 'sort']);
        });

        $now = now();

        DB::table('outreach_templates')->insert([
            [
                'name' => 'First contact — email',
                'channel' => 'email',
                'subject' => 'Your page on Arcane City',
                'body' => "Hi {{name}},\n\n"
                    ."I run Arcane City, a calendar of shows and events. I added a page for {{name}} so people can find you there: {{url}}\n\n"
                    ."Could you take a look and tell me if anything is wrong or missing? If you'd like to run the page yourself, you can take it over here: {{claim_link}}\n\n"
                    ."If you'd rather not be listed, just say so and I'll sort it out.\n\n"
                    .'{{sender_name}}',
                'is_follow_up' => false,
                'sort' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Follow-up — email',
                'channel' => 'email',
                'subject' => 'Re: Your page on Arcane City',
                'body' => "Hi {{name}},\n\n"
                    ."I wrote a little while ago about the page I added for you on Arcane City: {{url}}\n\n"
                    ."No reply needed if it looks fine. If you'd like to correct it or take it over, let me know and I'll help.\n\n"
                    .'{{sender_name}}',
                'is_follow_up' => true,
                'sort' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'First contact — Instagram',
                'channel' => 'instagram',
                'subject' => null,
                'body' => "Hi {{name}}, I run Arcane City, a calendar of shows and events. I added a page for you: {{url}}\n\n"
                    ."Could you check it and tell me if anything is off? If you want to take it over, you can here: {{claim_link}}\n\n"
                    .'{{sender_name}}',
                'is_follow_up' => false,
                'sort' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Follow-up — Instagram',
                'channel' => 'instagram',
                'subject' => null,
                'body' => "Hi {{name}}, following up on my note about your page on Arcane City: {{url}}\n\n"
                    ."No need to reply if it looks right. If it needs changes, tell me and I'll fix it.\n\n"
                    .'{{sender_name}}',
                'is_follow_up' => true,
                'sort' => 40,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_templates');
    }
};
