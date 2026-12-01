<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production holds these columns as mediumtext; a fresh install built them as
 * text, which stops at 64 KB (#2430). A restore of production data into a new
 * install could have cut a long description short. Nothing changes on a
 * database where they are already mediumtext.
 */
return new class extends Migration
{
    /**
     * table => its columns.
     *
     * @var array<string, list<string>>
     */
    private array $columns = [
        'actions' => ['description', 'changes'],
        'activities' => ['message', 'changes'],
        'comments' => ['message'],
        'entities' => ['description'],
        'event_reviews' => ['review'],
        'forums' => ['description'],
        'posts' => ['description', 'body'],
        'profiles' => ['bio'],
        'response_types' => ['description'],
        'series' => ['description'],
        'threads' => ['description', 'body'],
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $names) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $existing = collect(Schema::getColumns($table))->keyBy('name');

            foreach ($names as $name) {
                $column = $existing->get($name);

                if ($column === null || $column['type_name'] !== 'text') {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($name, $column) {
                    // charset and collation are named so a table with another default doesn't change them
                    $blueprint->mediumText($name)
                        ->charset('utf8mb4')
                        ->collation('utf8mb4_unicode_ci')
                        ->nullable($column['nullable'])
                        ->change();
                });
            }
        }
    }

    /**
     * Left as mediumtext: narrowing a column could cut its contents short.
     */
    public function down(): void
    {
    }
};
