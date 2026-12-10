<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skill_review_schedules', function (Blueprint $t): void {
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('student_id');
            $t->foreignUlid('skill_version_id')->constrained('skill_versions');
            $t->unsignedTinyInteger('interval_index')->default(0);
            $t->timestamp('due_at');
            $t->timestamp('last_reviewed_at')->nullable();
            $t->boolean('needs_review_practice')->default(false);
            $t->primary(['school_id', 'student_id', 'skill_version_id'], 'review_skill_key');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('student_profiles');
            $t->index(['school_id', 'student_id', 'due_at'], 'review_due_idx');
        });
        Schema::create('stage_overrides', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('assignment_id');
            $t->ulid('student_id');
            $t->foreignUlid('stage_id')->constrained('game_stages');
            $t->ulid('actor_membership_id');
            $t->string('action', 20);
            $t->text('reason');
            $t->timestamp('created_at');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'override_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('game_recipients');
            $t->foreign(['school_id', 'actor_membership_id'])->references(['school_id', 'id'])->on('memberships');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_overrides');
        Schema::dropIfExists('skill_review_schedules');
    }
};
