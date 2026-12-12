<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('copies legacy records and their references before switching to auto increment identifiers', function (): void {
    $migration = 'database/migrations/2026_12_11_000002_convert_domain_ids_to_auto_increment.php';
    $paths = array_map(fn (string $file) => 'database/migrations/'.basename($file), glob(database_path('migrations/*.php')));
    $legacy = array_values(array_filter($paths, fn (string $path) => strcmp($path, $migration) < 0));

    try {
        expect(Artisan::call('migrate:fresh', ['--path' => $legacy, '--force' => true]))->toBe(0);
        $user = (string) Str::ulid();
        $school = (string) Str::ulid();
        $membership = (string) Str::ulid();
        $grade = (string) Str::ulid();
        $subject = (string) Str::ulid();
        DB::table('users')->insert(['id' => $user, 'name' => 'Legacy manager', 'username' => 'legacy']);
        DB::table('schools')->insert(['id' => $school, 'name' => 'Legacy school', 'slug' => 'legacy']);
        DB::table('memberships')->insert(['id' => $membership, 'school_id' => $school, 'user_id' => $user]);
        DB::table('membership_roles')->insert(['school_id' => $school, 'membership_id' => $membership, 'role' => 'manager']);
        DB::table('grades')->insert(['id' => $grade, 'level' => 4, 'title' => 'Grade']);
        DB::table('subjects')->insert(['id' => $subject, 'grade_id' => $grade, 'title' => 'Subject']);
        DB::table('audit_logs')->insert(['id' => (string) Str::ulid(), 'school_id' => $school, 'actor_id' => $user, 'entity_id' => $school, 'action' => 'school.created', 'created_at' => now()]);

        expect(Artisan::call('migrate', ['--path' => [$migration], '--force' => true]))->toBe(0);
        $newUser = DB::table('users')->where('username', 'legacy')->value('id');
        $newSchool = DB::table('schools')->where('slug', 'legacy')->value('id');
        $newMembership = DB::table('memberships')->first();
        expect($newSchool)->toBe('1');
        expect($newUser)->toBe('1');
        expect($newMembership->user_id)->toBe($newUser);
        expect($newMembership->school_id)->toBe($newSchool);
        expect(DB::table('membership_roles')->first()->membership_id)->toBe($newMembership->id);
        expect(DB::table('subjects')->first()->grade_id)->toBe(DB::table('grades')->value('id'));
        expect(DB::table('audit_logs')->first()->legacy_entity_id)->toBe($school);
        expect(DB::table('audit_logs')->first()->entity_id)->toBe($newSchool);
        require_once database_path('migrations/support/NumericSchema.php');
        expect(Schema::hasTable('old_users'))->toBeFalse();
        foreach (NumericSchema::TABLES as $table) {
            expect(Schema::hasTable('old_'.$table))->toBeFalse();
        }

        $next = DB::table('schools')->insertGetId(['name' => 'Second school', 'slug' => 'second']);
        expect($next)->toBe(2);

        expect(fn () => DB::table('subjects')->insert(['grade_id' => '999999', 'title' => 'Orphan']))
            ->toThrow(QueryException::class);

        foreach (NumericSchema::TABLES as $table) {
            $id = collect(Schema::getColumns($table))->firstWhere('name', 'id');
            expect($id['auto_increment'])->toBeTrue();
        }
    } finally {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
    }
});
