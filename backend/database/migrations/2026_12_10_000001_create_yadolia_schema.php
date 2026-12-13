<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/support/NumericSchema.php';

return new class extends Migration
{
    public function up(): void
    {
        // The project has not shipped a production schema yet. Build the final
        // numeric schema directly; do not create a legacy ULID schema and copy
        // it through shadow/old_* tables.
        NumericSchema::create();
        foreach (NumericSchema::TABLES as $table) {
            Schema::rename('n_'.$table, $table);
        }

        Schema::create('sessions', function (Blueprint $t): void {
            $t->string('id')->primary();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::table('users', function (Blueprint $t): void {
            $t->string('first_name', 60)->nullable();
            $t->string('last_name', 60)->nullable();
            $t->string('national_id', 10)->nullable()->unique();
            $t->string('mobile', 11)->nullable();
            $t->boolean('manager_candidate')->default(false);
        });
        Schema::table('schools', function (Blueprint $t): void {
            $t->string('address', 500)->nullable();
        });
        Schema::create('school_grades', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('schools');
            $t->foreignId('grade_id')->constrained('grades');
            $t->unique(['school_id', 'grade_id']);
        });

        Schema::create('education_stages', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('system_id')->constrained('education_systems');
            $t->string('code', 40);
            $t->string('title', 120);
            $t->unique(['system_id', 'code']);
        });
        Schema::table('grades', function (Blueprint $t): void {
            $t->foreignId('stage_id')->nullable()->constrained('education_stages');
        });
        Schema::create('education_branches', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('stage_id')->constrained('education_stages');
            $t->string('code', 40);
            $t->string('title', 120);
            $t->unique(['stage_id', 'code']);
        });
        Schema::create('education_groups', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('branch_id')->constrained('education_branches');
            $t->string('code', 40);
            $t->string('title', 120);
            $t->unique(['branch_id', 'code']);
        });
        Schema::create('education_tracks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('group_id')->constrained('education_groups');
            $t->string('code', 80);
            $t->string('title', 120);
            $t->unique(['group_id', 'code']);
        });
        Schema::create('grade_track_subjects', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('track_id')->constrained('education_tracks');
            $t->foreignId('subject_id')->constrained('subjects');
            $t->unique(['track_id', 'subject_id']);
        });
        Schema::create('school_grade_tracks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('schools');
            $t->foreignId('grade_id')->constrained('grades');
            $t->foreignId('track_id')->constrained('education_tracks');
            $t->unique(['school_id', 'grade_id', 'track_id']);
        });
        Schema::table('classrooms', function (Blueprint $t): void {
            $t->foreignId('track_id')->nullable()->constrained('education_tracks');
        });
        Schema::create('textbooks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('system_id')->constrained('education_systems');
            // A textbook belongs to exactly one catalog subject. The grade is
            // derived from subjects.grade_id, so a book cannot cross grades.
            $t->foreignId('subject_id')->nullable()->constrained('subjects');
            $t->string('official_code', 80);
            $t->string('edition', 30);
            $t->string('title', 200);
            $t->string('source_url', 2048);
            $t->string('storage_path', 255)->nullable();
            $t->boolean('published')->default(false);
            $t->json('source_metadata')->nullable();
            $t->unique(['system_id', 'official_code', 'edition', 'subject_id']);
        });
        // A book may be shared by multiple tracks, but all those tracks refer
        // to the single subject stored on textbooks.subject_id.
        Schema::create('textbook_tracks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('textbook_id')->constrained('textbooks')->cascadeOnDelete();
            $t->foreignId('track_id')->constrained('education_tracks')->cascadeOnDelete();
            $t->unique(['textbook_id', 'track_id']);
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            foreach ([
                'textbook_tracks', 'textbooks', 'school_grade_tracks', 'grade_track_subjects',
                'education_tracks', 'education_groups', 'education_branches', 'education_stages',
                'school_grades', 'sessions',
            ] as $table) {
                Schema::dropIfExists($table);
            }
            foreach (array_reverse(NumericSchema::TABLES) as $table) {
                Schema::dropIfExists($table);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};
