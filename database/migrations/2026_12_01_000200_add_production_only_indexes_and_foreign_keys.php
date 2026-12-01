<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes, foreign keys and one column that production has and no migration
 * made, so a fresh install lacked them (#2430):
 *
 *  - events.slug is unique (a fresh install had a plain index)
 *  - events.series_id points at series, and is emptied when the series goes
 *  - tags.updated_by, and created_by / updated_by pointing at users
 *  - alias_entity is unique on its pair of ids
 *  - indexes on event_responses.created_at and users.user_status_id
 *
 * Nothing changes on a database that already has them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->uniqueEventSlug();
        $this->eventSeriesForeignKey();
        $this->tagUsers();
        $this->uniqueAliasEntity();

        if (!Schema::hasIndex('event_responses', ['created_at'])) {
            Schema::table('event_responses', function (Blueprint $table) {
                $table->index('created_at');
            });
        }

        if (!Schema::hasIndex('users', ['user_status_id'])) {
            Schema::table('users', function (Blueprint $table) {
                $table->index('user_status_id');
            });
        }
    }

    /**
     * Only what this migration added under its own names comes off; the renamed
     * slugs, emptied ids and removed repeats are not restored.
     */
    public function down(): void
    {
        if (Schema::hasIndex('users', 'users_user_status_id_index')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex('users_user_status_id_index');
            });
        }

        if (Schema::hasIndex('alias_entity', 'alias_entity_entity_id_alias_id_unique')) {
            Schema::table('alias_entity', function (Blueprint $table) {
                $table->dropUnique('alias_entity_entity_id_alias_id_unique');
            });
        }

        if (Schema::hasIndex('events', 'events_slug_unique')) {
            Schema::table('events', function (Blueprint $table) {
                $table->dropUnique('events_slug_unique');
                $table->index('slug');
            });
        }
    }

    private function uniqueEventSlug(): void
    {
        if (Schema::hasIndex('events', ['slug'], 'unique')) {
            return;
        }

        $repeated = DB::table('events')->select('slug')->groupBy('slug')->havingRaw('COUNT(*) > 1')->pluck('slug');

        foreach ($repeated as $slug) {
            $n = 2;

            // the earliest keeps the slug
            foreach (DB::table('events')->where('slug', $slug)->orderBy('id')->pluck('id')->skip(1) as $id) {
                while (DB::table('events')->where('slug', $slug.'-'.$n)->exists()) {
                    ++$n;
                }

                DB::table('events')->where('id', $id)->update(['slug' => $slug.'-'.$n]);
            }
        }

        Schema::table('events', function (Blueprint $table) {
            // by column: the plain index may have been added under another name
            if (Schema::hasIndex('events', ['slug'])) {
                $table->dropIndex(collect(Schema::getIndexes('events'))
                    ->first(fn (array $index) => $index['columns'] === ['slug'])['name']);
            }

            $table->unique('slug');
        });
    }

    private function eventSeriesForeignKey(): void
    {
        if ($this->hasForeignKey('events', 'series_id')) {
            return;
        }

        // a series that was deleted without the key left its id behind
        DB::table('events')
            ->whereNotNull('series_id')
            ->whereNotIn('series_id', DB::table('series')->select('id'))
            ->update(['series_id' => null]);

        Schema::table('events', function (Blueprint $table) {
            $table->foreign('series_id', 'event_series_fk')->references('id')->on('series')->nullOnDelete();
        });
    }

    private function tagUsers(): void
    {
        if (!Schema::hasColumn('tags', 'updated_by')) {
            Schema::table('tags', function (Blueprint $table) {
                $table->unsignedInteger('updated_by')->nullable()->after('created_by');
            });
        }

        foreach (['created_by' => 'tag_created_by_fk', 'updated_by' => 'tag_updated_by_fk'] as $column => $name) {
            if ($this->hasForeignKey('tags', $column)) {
                continue;
            }

            DB::table('tags')
                ->whereNotNull($column)
                ->whereNotIn($column, DB::table('users')->select('id'))
                ->update([$column => null]);

            // MySQL indexes the column itself when the key is added and it has none
            Schema::table('tags', function (Blueprint $table) use ($column, $name) {
                $table->foreign($column, $name)->references('id')->on('users')->nullOnDelete()->cascadeOnUpdate();
            });
        }
    }

    /**
     * The table has no id to tell two copies of a row apart, so each repeated
     * pair is deleted and its earliest row put back.
     */
    private function uniqueAliasEntity(): void
    {
        $pair = ['entity_id', 'alias_id'];

        if (Schema::hasIndex('alias_entity', $pair, 'unique')) {
            return;
        }

        $repeated = DB::table('alias_entity')->select($pair)->groupBy($pair)->havingRaw('COUNT(*) > 1')->get();

        foreach ($repeated as $row) {
            DB::transaction(function () use ($row) {
                $rows = fn () => DB::table('alias_entity')
                    ->where('entity_id', $row->entity_id)
                    ->where('alias_id', $row->alias_id);

                $keep = $rows()->orderBy('created_at')->first();

                $rows()->delete();
                DB::table('alias_entity')->insert((array) $keep);
            });
        }

        Schema::table('alias_entity', function (Blueprint $table) use ($pair) {
            $table->unique($pair);
        });
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        return collect(Schema::getForeignKeys($table))->contains(fn (array $key) => $key['columns'] === [$column]);
    }
};
