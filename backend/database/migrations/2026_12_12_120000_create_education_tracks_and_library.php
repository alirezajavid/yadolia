<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
            $t->string('official_code', 80);
            $t->string('edition', 30);
            $t->string('title', 200);
            $t->string('source_url', 2048);
            $t->string('storage_path', 255)->nullable();
            $t->boolean('published')->default(false);
            $t->json('source_metadata')->nullable();
            $t->unique(['system_id', 'official_code', 'edition']);
        });
        Schema::create('textbook_subjects', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('textbook_id')->constrained('textbooks')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects');
            $t->foreignId('track_id')->nullable()->constrained('education_tracks');
            $t->index(['subject_id', 'track_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('textbook_subjects');
        Schema::dropIfExists('textbooks');
        Schema::table('classrooms', fn (Blueprint $t) => $t->dropConstrainedForeignId('track_id'));
        Schema::dropIfExists('school_grade_tracks');
        Schema::dropIfExists('grade_track_subjects');
        Schema::dropIfExists('education_tracks');
        Schema::dropIfExists('education_groups');
        Schema::dropIfExists('education_branches');
        Schema::table('grades', fn (Blueprint $t) => $t->dropConstrainedForeignId('stage_id'));
        Schema::dropIfExists('education_stages');
    }
};
