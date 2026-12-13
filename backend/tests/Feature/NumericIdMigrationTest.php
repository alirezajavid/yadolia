<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the final numeric schema directly without legacy tables', function (): void {
    require_once database_path('migrations/support/NumericSchema.php');

    try {
        expect(Artisan::call('migrate:fresh', ['--force' => true]))->toBe(0);

        foreach (NumericSchema::TABLES as $table) {
            expect(Schema::hasTable($table))->toBeTrue()
                ->and(Schema::hasTable('n_'.$table))->toBeFalse()
                ->and(Schema::hasTable('old_'.$table))->toBeFalse();

            $id = collect(Schema::getColumns($table))->firstWhere('name', 'id');
            expect($id)->not->toBeNull()
                ->and($id['auto_increment'])->toBeTrue();
        }

        expect(Schema::hasTable('sessions'))->toBeTrue()
            ->and(Schema::hasColumns('users', [
                'first_name', 'last_name', 'national_id', 'mobile',
                'manager_candidate', 'must_change_password',
            ]))->toBeTrue()
            ->and(Schema::hasColumns('schools', ['address']))->toBeTrue()
            ->and(Schema::hasColumns('questions', ['system_id', 'subject_id']))->toBeTrue()
            ->and(Schema::hasColumns('skills', ['subject_id']))->toBeTrue()
            ->and(Schema::hasColumns('textbooks', ['subject_id']))->toBeTrue()
            ->and(Schema::hasTable('textbook_tracks'))->toBeTrue()
            ->and(Schema::hasTable('textbook_subjects'))->toBeFalse();

        $user = DB::table('users')->insertGetId(['name' => 'مدیر آزمایشی', 'username' => 'baseline-admin']);
        $school = DB::table('schools')->insertGetId(['name' => 'مدرسه آزمایشی', 'slug' => 'baseline-school']);
        DB::table('memberships')->insert(['school_id' => $school, 'user_id' => $user]);

        expect($user)->toBe(1)
            ->and($school)->toBe(1)
            ->and(DB::table('users')->where('id', $user)->value('must_change_password'))->toBe(0);
    } finally {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
    }
});
