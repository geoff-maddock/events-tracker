<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Column definitions that differed between production and a fresh install
 * (#2430), brought to one definition. Each step looks at the column first, so
 * it only runs where the column is still the other way.
 *
 * A fresh install changes to what production has:
 *  - aliases.name is utf8mb4 (it was latin1, which can't hold every name)
 *  - event_shares has an int id and datetime dates, as the table was first made
 *  - profiles.setting_public_profile defaults to 0 (the Profile model sets it
 *    for a new profile, so the default only matters to a raw insert)
 *
 * Production changes to what a fresh install has:
 *  - the flags below are "not null" (no row holds a null)
 *  - event_types.slug is "not null", and event_types.short goes: no code reads
 *    it and every row has it empty
 */
return new class extends Migration
{
    /**
     * Flags that were nullable on production: table => column => default.
     *
     * @var array<string, array<string, int>>
     */
    private array $flags = [
        'events' => ['do_not_repost' => 0],
        'profiles' => [
            'setting_weekly_update' => 1,
            'setting_daily_update' => 0,
            'setting_instant_update' => 0,
            'setting_forum_update' => 0,
            'setting_public_profile' => 0,
        ],
    ];

    public function up(): void
    {
        $this->aliasNames();
        $this->eventShares();
        $this->flags();
        $this->userStatus();
        $this->eventTypes();
    }

    /**
     * Not reversed: each of these is the definition both kinds of database now share.
     */
    public function down(): void
    {
    }

    private function aliasNames(): void
    {
        if ($this->column('aliases', 'name')['collation'] === 'utf8mb4_unicode_ci') {
            return;
        }

        Schema::table('aliases', function (Blueprint $table) {
            $table->string('name', 64)->charset('utf8mb4')->collation('utf8mb4_unicode_ci')->nullable()->change();
        });
    }

    private function eventShares(): void
    {
        if ($this->column('event_shares', 'id')['type_name'] === 'bigint') {
            Schema::table('event_shares', function (Blueprint $table) {
                $table->unsignedInteger('id')->autoIncrement()->change();
            });
        }

        foreach (['created_at', 'posted_at', 'updated_at'] as $name) {
            if ($this->column('event_shares', $name)['type_name'] === 'timestamp') {
                Schema::table('event_shares', function (Blueprint $table) use ($name) {
                    $table->dateTime($name)->nullable()->change();
                });
            }
        }
    }

    private function flags(): void
    {
        foreach ($this->flags as $table => $flags) {
            foreach ($flags as $name => $default) {
                $column = $this->column($table, $name);

                // "0" and "'0'" both come back, by server version
                if (!$column['nullable'] && (int) trim((string) $column['default'], "'") === $default) {
                    continue;
                }

                DB::table($table)->whereNull($name)->update([$name => $default]);

                Schema::table($table, function (Blueprint $blueprint) use ($name, $default) {
                    $blueprint->boolean($name)->default($default)->change();
                });
            }
        }
    }

    private function userStatus(): void
    {
        if (!$this->column('users', 'user_status_id')['nullable']) {
            return;
        }

        DB::table('users')->whereNull('user_status_id')->update(['user_status_id' => 1]);

        Schema::table('users', function (Blueprint $table) {
            $table->integer('user_status_id')->default(1)->change();
        });
    }

    private function eventTypes(): void
    {
        if (Schema::hasColumn('event_types', 'short')) {
            Schema::table('event_types', function (Blueprint $table) {
                $table->dropColumn('short');
            });
        }

        if (!$this->column('event_types', 'slug')['nullable']) {
            return;
        }

        foreach (DB::table('event_types')->whereNull('slug')->get() as $type) {
            DB::table('event_types')->where('id', $type->id)->update(['slug' => Str::slug($type->name)]);
        }

        Schema::table('event_types', function (Blueprint $table) {
            $table->string('slug')->charset('utf8mb4')->collation('utf8mb4_unicode_ci')->change();
        });
    }

    /**
     * @return array{name: string, type_name: string, nullable: bool, default: mixed, collation: ?string}
     */
    private function column(string $table, string $name): array
    {
        return collect(Schema::getColumns($table))->firstWhere('name', $name);
    }
};
