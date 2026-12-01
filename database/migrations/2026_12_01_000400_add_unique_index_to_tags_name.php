<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A fresh install has a unique index on tags.name; production never had one
 * (#2430). The slug is already unique there and no two tags share a name, so
 * production gets the index too.
 *
 * Last of the #2430 migrations on purpose: if two tags do share a name it
 * stops here with their names, and the others have already run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('tags', ['name'], 'unique')) {
            return;
        }

        $repeated = DB::table('tags')->select('name')->groupBy('name')->havingRaw('COUNT(*) > 1')->pluck('name');

        if ($repeated->isNotEmpty()) {
            throw new RuntimeException(
                'tags.name can\'t be made unique: more than one tag is named '.$repeated->implode(', ')
                .'. Merge or rename them, then run migrate again.'
            );
        }

        Schema::table('tags', function (Blueprint $table) {
            $table->unique('name');
        });
    }

    public function down(): void
    {
        // by name: a unique index that was already there under another name is not this migration's
        if (Schema::hasIndex('tags', 'tags_name_unique')) {
            Schema::table('tags', function (Blueprint $table) {
                $table->dropUnique('tags_name_unique');
            });
        }
    }
};
