<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('owner_school_id')->nullable()->constrained('schools');
            $t->foreignUlid('owner_user_id')->constrained('users');
            $t->string('scope', 20);
            $t->timestamps();
        });
        Schema::create('game_versions', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('game_id')->constrained('games');
            $t->unsignedInteger('version');
            $t->foreignUlid('subject_id')->constrained('subjects');
            $t->string('title', 120);
            $t->text('description')->nullable();
            $t->json('definition_json');
            $t->string('content_hash', 64);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['game_id', 'version']);
        });
        Schema::create('game_stages', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('game_version_id')->constrained('game_versions');
            $t->unsignedSmallInteger('position');
            $t->string('title', 120);
            $t->json('rules_json');
            $t->unique(['game_version_id', 'position']);
            $t->unique(['game_version_id', 'id']);
        });
        Schema::create('game_stage_questions', function (Blueprint $t): void {
            $t->foreignUlid('stage_id')->constrained('game_stages');
            $t->foreignUlid('question_version_id')->constrained('question_versions');
            $t->primary(['stage_id', 'question_version_id']);
        });
        Schema::create('game_assignments', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->foreignUlid('game_version_id')->constrained('game_versions');
            $t->ulid('classroom_id');
            $t->ulid('actor_membership_id');
            $t->timestamp('starts_at');
            $t->timestamp('due_at')->nullable();
            $t->unsignedSmallInteger('attempt_limit')->nullable();
            $t->boolean('mandatory')->default(false);
            $t->string('state', 20)->default('active');
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->foreign(['school_id', 'classroom_id'])->references(['school_id', 'id'])->on('classrooms');
            $t->foreign(['school_id', 'actor_membership_id'])->references(['school_id', 'id'])->on('memberships');
        });
        Schema::create('game_recipients', function (Blueprint $t): void {
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('assignment_id');
            $t->ulid('student_id');
            $t->primary(['assignment_id', 'student_id']);
            $t->unique(['school_id', 'assignment_id', 'student_id'], 'recipient_tenant_key');
            $t->foreign(['school_id', 'assignment_id'])->references(['school_id', 'id'])->on('game_assignments');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('student_profiles');
        });
        Schema::create('game_sessions', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('assignment_id');
            $t->ulid('student_id');
            $t->foreignUlid('stage_id')->constrained('game_stages');
            $t->unsignedSmallInteger('attempt');
            $t->ulid('start_key');
            $t->string('state', 20)->default('active');
            $t->timestamp('started_at', 3);
            $t->timestamp('completed_at', 3)->nullable();
            $t->unsignedInteger('accuracy_bp')->nullable();
            $t->unsignedInteger('speed_bp')->nullable();
            $t->unsignedInteger('educational_bp')->nullable();
            $t->unsignedInteger('game_score')->default(0);
            $t->boolean('stage_success')->default(false);
            $t->unique(['school_id', 'id']);
            $t->unique(['assignment_id', 'student_id', 'stage_id', 'attempt'], 'session_attempt_key');
            $t->unique(['assignment_id', 'student_id', 'start_key'], 'session_start_key');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'session_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('game_recipients');
        });
        Schema::create('game_start_requests', function (Blueprint $t): void {
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('assignment_id');
            $t->ulid('student_id');
            $t->ulid('request_id');
            $t->ulid('session_id');
            $t->primary(['assignment_id', 'student_id', 'request_id'], 'game_start_key');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'start_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('game_recipients');
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('game_sessions');
        });
        Schema::create('game_session_items', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('session_id');
            $t->foreignUlid('question_version_id')->constrained('question_versions');
            $t->unsignedSmallInteger('position');
            $t->json('prompt_json');
            $t->json('answer_spec_json');
            $t->string('kind', 30);
            $t->string('engine_version', 20)->default('1');
            $t->unsignedInteger('expected_time_ms')->nullable();
            $t->unsignedTinyInteger('difficulty');
            $t->string('concept_key', 160)->nullable();
            $t->json('skills_json');
            $t->timestamp('served_at', 3)->nullable();
            $t->timestamp('answered_at', 3)->nullable();
            $t->unsignedInteger('active_ms')->nullable();
            $t->boolean('timing_valid')->default(true);
            $t->json('submitted_json')->nullable();
            $t->boolean('correct')->nullable();
            $t->unique(['school_id', 'id']);
            $t->unique(['session_id', 'position']);
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('game_sessions');
        });
        Schema::create('game_performance_events', function (Blueprint $t): void {
            $t->ulid('id');
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('session_id');
            $t->ulid('item_id')->nullable();
            $t->primary(['school_id', 'id'], 'event_tenant_key');
            $t->string('type', 40);
            $t->string('payload_hash', 64);
            $t->json('response_json');
            $t->timestamp('occurred_at', 3);
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('game_sessions');
            $t->foreign(['school_id', 'item_id'])->references(['school_id', 'id'])->on('game_session_items');
        });
        Schema::create('game_stage_progress', function (Blueprint $t): void {
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('assignment_id');
            $t->ulid('student_id');
            $t->foreignUlid('stage_id')->constrained('game_stages');
            $t->timestamp('unlocked_at', 3);
            $t->timestamp('passed_at', 3)->nullable();
            $t->primary(['assignment_id', 'student_id', 'stage_id'], 'stage_progress_key');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'progress_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('game_recipients');
        });
        Schema::create('skill_evidence', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('student_id');
            $t->ulid('session_id');
            $t->ulid('item_id');
            $t->foreignUlid('skill_version_id')->constrained('skill_versions');
            $t->unsignedSmallInteger('weight_bp');
            $t->boolean('correct');
            $t->unsignedInteger('active_ms')->nullable();
            $t->timestamp('observed_at', 3);
            $t->unique(['item_id', 'skill_version_id'], 'evidence_item_skill_key');
            $t->index(['school_id', 'student_id', 'skill_version_id'], 'evidence_student_skill_idx');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('student_profiles');
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('game_sessions');
            $t->foreign(['school_id', 'item_id'])->references(['school_id', 'id'])->on('game_session_items');
        });
    }

    public function down(): void
    {
        foreach (['skill_evidence', 'game_stage_progress', 'game_performance_events', 'game_session_items', 'game_start_requests', 'game_sessions', 'game_recipients', 'game_assignments', 'game_stage_questions', 'game_stages', 'game_versions', 'games'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
