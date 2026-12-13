<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class NumericSchema
{
    public const TABLES = [
        'users',
        'schools',
        'memberships',
        'membership_roles',
        'subscription_plans',
        'school_subscriptions',
        'academic_years',
        'grades',
        'subjects',
        'classrooms',
        'classroom_subjects',
        'teacher_assignments',
        'student_profiles',
        'enrollments',
        'student_access_grants',
        'account_invitations',
        'parent_links',
        'audit_logs',
        'school_access_requests',
        'education_systems',
        'curriculum_versions',
        'skills',
        'skill_versions',
        'curriculum_nodes',
        'questions',
        'question_versions',
        'question_version_skills',
        'games',
        'game_versions',
        'game_stages',
        'game_stage_questions',
        'game_assignments',
        'game_recipients',
        'game_sessions',
        'game_start_requests',
        'game_session_items',
        'game_performance_events',
        'game_stage_progress',
        'skill_evidence',
        'skill_review_schedules',
        'stage_overrides',
        'reward_grants',
    ];

    public static function create(): void
    {
        Schema::create('n_users', function (Blueprint $t): void {
            $t->id();
            $t->string('username', 80)->nullable()->unique();
            $t->string('password')->nullable();
            $t->string('name', 120);
            $t->boolean('active')->default(true);
            $t->boolean('super_admin')->default(false);
            $t->boolean('must_change_password')->default(false);
            $t->timestamps();
        });
        Schema::create('n_schools', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 120);
            $t->string('slug', 80)->unique();
            $t->boolean('active')->default(true);
            $t->string('student_auth_mode', 20)->default('link_only');
            $t->unsignedInteger('student_auth_epoch')->default(1);
            $t->json('branding')->nullable();
            $t->timestamps();
        });
        Schema::create('n_memberships', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->foreignId('user_id')->constrained('n_users');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'user_id']);
        });
        Schema::create('n_membership_roles', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('membership_id');
            $t->string('role', 20);
            $t->unique(['membership_id', 'role']);
            $t->foreign(['school_id', 'membership_id'])->references(['school_id', 'id'])->on('n_memberships');
        });
        Schema::create('n_subscription_plans', function (Blueprint $t): void {
            $t->id();
            $t->string('key', 80)->unique();
            $t->string('title', 120);
            $t->string('kind', 20);
            $t->unsignedInteger('max_classrooms')->nullable();
            $t->unsignedInteger('max_students_per_classroom')->nullable();
            $t->timestamps();
        });
        Schema::create('n_school_subscriptions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->foreignId('plan_id')->constrained('n_subscription_plans');
            $t->string('state', 20);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->foreignId('activated_by')->constrained('n_users');
            $t->timestamps();
            $t->index(['school_id', 'ended_at']);
        });
        Schema::create('n_academic_years', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->string('title', 80);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'title']);
        });
        Schema::create('n_grades', function (Blueprint $t): void {
            $t->id();
            $t->unsignedTinyInteger('level')->unique();
            $t->string('title', 80);
        });
        Schema::create('n_subjects', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('grade_id')->constrained('n_grades');
            $t->string('title', 100);
            $t->unique(['grade_id', 'title']);
        });
        Schema::create('n_classrooms', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('academic_year_id');
            $t->foreignId('grade_id')->constrained('n_grades');
            $t->string('name', 100);
            $t->string('state', 20)->default('active');
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'academic_year_id', 'name']);
            $t->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('n_academic_years');
            $t->index(['school_id', 'state']);
        });
        Schema::create('n_classroom_subjects', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('classroom_id');
            $t->foreignId('subject_id')->constrained('n_subjects');
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'classroom_id', 'subject_id']);
            $t->foreign(['school_id', 'classroom_id'])->references(['school_id', 'id'])->on('n_classrooms');
        });
        Schema::create('n_teacher_assignments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('teacher_membership_id');
            $t->unsignedBigInteger('classroom_subject_id');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->foreign(['school_id', 'teacher_membership_id'])->references(['school_id', 'id'])->on('n_memberships');
            $t->foreign(['school_id', 'classroom_subject_id'])->references(['school_id', 'id'])->on('n_classroom_subjects');
            $t->index(['school_id', 'teacher_membership_id', 'ends_at'], 'n_teacher_assignments_scope_idx');
        });
        Schema::create('n_student_profiles', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('membership_id');
            $t->string('display_name', 120);
            $t->boolean('active')->default(true);
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'membership_id']);
            $t->foreign(['school_id', 'membership_id'])->references(['school_id', 'id'])->on('n_memberships');
        });
        Schema::create('n_enrollments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('student_id');
            $t->unsignedBigInteger('classroom_id');
            $t->timestamp('joined_at');
            $t->timestamp('left_at')->nullable();
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('n_student_profiles');
            $t->foreign(['school_id', 'classroom_id'])->references(['school_id', 'id'])->on('n_classrooms');
            $t->index(['school_id', 'classroom_id', 'left_at']);
        });
        Schema::create('n_student_access_grants', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('student_id');
            $t->unsignedBigInteger('issued_by_membership_id');
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('n_student_profiles');
            $t->foreign(['school_id', 'issued_by_membership_id'], 'n_student_grant_issuer_fk')->references(['school_id', 'id'])->on('n_memberships');
        });
        Schema::create('n_account_invitations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('membership_id');
            $t->string('role', 20);
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('redeemed_at')->nullable();
            $t->foreign(['school_id', 'membership_id'])->references(['school_id', 'id'])->on('n_memberships');
        });
        Schema::create('n_parent_links', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('parent_membership_id');
            $t->unsignedBigInteger('student_id');
            $t->foreignId('verified_by_user_id')->constrained('n_users');
            $t->timestamp('verified_at');
            $t->timestamp('revoked_at')->nullable();
            $t->foreign(['school_id', 'parent_membership_id'])->references(['school_id', 'id'])->on('n_memberships');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('n_student_profiles');
            $t->index(['school_id', 'parent_membership_id', 'revoked_at']);
        });
        Schema::create('n_audit_logs', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->nullable()->constrained('n_schools');
            $t->foreignId('actor_id')->nullable()->constrained('n_users');
            $t->string('action', 80);
            $t->json('redacted_diff')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('legacy_entity_id', 26)->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('n_school_access_requests', function (Blueprint $t): void {
            $t->id();
            $t->string('school_name', 120);
            $t->string('contact_name', 120);
            $t->string('contact_email', 254)->nullable();
            $t->string('contact_phone', 40)->nullable();
            $t->text('message')->nullable();
            $t->string('consent_version', 30);
            $t->timestamp('consent_at');
            $t->string('state', 20)->default('pending');
            $t->timestamps();
        });
        Schema::create('n_education_systems', function (Blueprint $t): void {
            $t->id();
            $t->string('code', 80)->unique();
            $t->string('title', 120);
            $t->string('locale', 10);
        });
        Schema::create('n_curriculum_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('system_id')->constrained('n_education_systems');
            $t->unsignedInteger('version');
            $t->string('title', 120);
            $t->timestamp('published_at')->nullable();
            $t->unique(['system_id', 'version']);
        });
        Schema::create('n_skills', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('system_id')->constrained('n_education_systems');
            $t->foreignId('subject_id')->constrained('n_subjects');
            $t->string('stable_code', 120);
            $t->unique(['system_id', 'subject_id', 'stable_code']);
        });
        Schema::create('n_skill_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('skill_id')->constrained('n_skills');
            $t->unsignedInteger('version');
            $t->string('title', 120);
            $t->text('definition')->nullable();
            $t->unsignedInteger('expected_time_ms')->nullable();
            $t->unique(['skill_id', 'version']);
        });
        Schema::create('n_curriculum_nodes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('version_id')->constrained('n_curriculum_versions');
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('kind', 20);
            $t->string('title', 120);
            $t->unsignedInteger('position')->default(0);
            $t->foreignId('skill_version_id')->nullable()->constrained('n_skill_versions');
            $t->unique(['version_id', 'id']);
            $t->foreign(['version_id', 'parent_id'])->references(['version_id', 'id'])->on('n_curriculum_nodes');
        });
        Schema::create('n_questions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('owner_school_id')->nullable()->constrained('n_schools');
            $t->foreignId('owner_user_id')->constrained('n_users');
            $t->foreignId('system_id')->constrained('n_education_systems');
            $t->foreignId('subject_id')->constrained('n_subjects');
            $t->string('scope', 20);
            $t->string('kind', 30);
            $t->timestamps();
        });
        Schema::create('n_question_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('question_id')->constrained('n_questions');
            $t->unsignedInteger('version');
            $t->json('prompt_json');
            $t->json('answer_spec_json');
            $t->text('explanation')->nullable();
            $t->unsignedTinyInteger('difficulty');
            $t->unsignedInteger('expected_time_ms')->nullable();
            $t->string('concept_key', 160)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['question_id', 'version']);
        });
        Schema::create('n_question_version_skills', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('question_version_id')->constrained('n_question_versions');
            $t->foreignId('skill_version_id')->constrained('n_skill_versions');
            $t->unsignedSmallInteger('weight_bp');
            $t->unique(['question_version_id', 'skill_version_id'], 'n_question_skill_pk');
        });
        Schema::create('n_games', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('owner_school_id')->nullable()->constrained('n_schools');
            $t->foreignId('owner_user_id')->constrained('n_users');
            $t->string('scope', 20);
            $t->timestamps();
        });
        Schema::create('n_game_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('game_id')->constrained('n_games');
            $t->unsignedInteger('version');
            $t->foreignId('subject_id')->constrained('n_subjects');
            $t->string('title', 120);
            $t->text('description')->nullable();
            $t->json('definition_json');
            $t->string('content_hash', 64);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['game_id', 'version']);
        });
        Schema::create('n_game_stages', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('game_version_id')->constrained('n_game_versions');
            $t->unsignedSmallInteger('position');
            $t->string('title', 120);
            $t->json('rules_json');
            $t->unique(['game_version_id', 'position']);
            $t->unique(['game_version_id', 'id']);
        });
        Schema::create('n_game_stage_questions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('stage_id')->constrained('n_game_stages');
            $t->foreignId('question_version_id')->constrained('n_question_versions');
            $t->unique(['stage_id', 'question_version_id']);
        });
        Schema::create('n_game_assignments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->foreignId('game_version_id')->constrained('n_game_versions');
            $t->unsignedBigInteger('classroom_id');
            $t->unsignedBigInteger('actor_membership_id');
            $t->timestamp('starts_at');
            $t->timestamp('due_at')->nullable();
            $t->unsignedSmallInteger('attempt_limit')->nullable();
            $t->boolean('mandatory')->default(false);
            $t->string('state', 20)->default('active');
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->foreign(['school_id', 'classroom_id'])->references(['school_id', 'id'])->on('n_classrooms');
            $t->foreign(['school_id', 'actor_membership_id'])->references(['school_id', 'id'])->on('n_memberships');
        });
        Schema::create('n_game_recipients', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('assignment_id');
            $t->unsignedBigInteger('student_id');
            $t->unique(['assignment_id', 'student_id']);
            $t->unique(['school_id', 'assignment_id', 'student_id'], 'n_recipient_tenant_key');
            $t->foreign(['school_id', 'assignment_id'])->references(['school_id', 'id'])->on('n_game_assignments');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('n_student_profiles');
        });
        Schema::create('n_game_sessions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('assignment_id');
            $t->unsignedBigInteger('student_id');
            $t->foreignId('stage_id')->constrained('n_game_stages');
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
            $t->unique(['assignment_id', 'student_id', 'stage_id', 'attempt'], 'n_session_attempt_key');
            $t->unique(['assignment_id', 'student_id', 'start_key'], 'n_session_start_key');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'n_session_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('n_game_recipients');
        });
        Schema::create('n_game_start_requests', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('assignment_id');
            $t->unsignedBigInteger('student_id');
            $t->ulid('request_id');
            $t->unsignedBigInteger('session_id');
            $t->unique(['assignment_id', 'student_id', 'request_id'], 'n_game_start_key');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'n_start_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('n_game_recipients');
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('n_game_sessions');
        });
        Schema::create('n_game_session_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('session_id');
            $t->foreignId('question_version_id')->nullable()->constrained('n_question_versions');
            $t->unsignedSmallInteger('position');
            $t->json('prompt_json');
            $t->json('answer_spec_json');
            $t->string('kind', 30);
            $t->string('engine_version', 20)->default('1');
            $t->unsignedInteger('expected_time_ms')->nullable();
            $t->unsignedTinyInteger('difficulty');
            $t->string('concept_key', 160)->nullable();
            $t->string('variant_key', 160)->nullable();
            $t->index(['school_id', 'concept_key'], 'n_item_concept_idx');
            $t->json('skills_json');
            $t->timestamp('served_at', 3)->nullable();
            $t->timestamp('answered_at', 3)->nullable();
            $t->unsignedInteger('active_ms')->nullable();
            $t->boolean('timing_valid')->default(true);
            $t->json('submitted_json')->nullable();
            $t->boolean('correct')->nullable();
            $t->unique(['school_id', 'id']);
            $t->unique(['session_id', 'position']);
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('n_game_sessions');
        });
        Schema::create('n_game_performance_events', function (Blueprint $t): void {
            $t->id();
            $t->ulid('event_key');
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('session_id');
            $t->unsignedBigInteger('item_id')->nullable();
            $t->unique(['school_id', 'event_key'], 'n_event_tenant_key');
            $t->string('type', 40);
            $t->string('payload_hash', 64);
            $t->json('response_json');
            $t->timestamp('occurred_at', 3);
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('n_game_sessions');
            $t->foreign(['school_id', 'item_id'])->references(['school_id', 'id'])->on('n_game_session_items');
        });
        Schema::create('n_game_stage_progress', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('assignment_id');
            $t->unsignedBigInteger('student_id');
            $t->foreignId('stage_id')->constrained('n_game_stages');
            $t->timestamp('unlocked_at', 3);
            $t->timestamp('passed_at', 3)->nullable();
            $t->unique(['assignment_id', 'student_id', 'stage_id'], 'n_stage_progress_key');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'n_progress_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('n_game_recipients');
        });
        Schema::create('n_skill_evidence', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('student_id');
            $t->unsignedBigInteger('session_id');
            $t->unsignedBigInteger('item_id');
            $t->foreignId('skill_version_id')->constrained('n_skill_versions');
            $t->unsignedSmallInteger('weight_bp');
            $t->boolean('correct');
            $t->unsignedInteger('active_ms')->nullable();
            $t->timestamp('observed_at', 3);
            $t->unique(['item_id', 'skill_version_id'], 'n_evidence_item_skill_key');
            $t->index(['school_id', 'student_id', 'skill_version_id'], 'n_evidence_student_skill_idx');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('n_student_profiles');
            $t->foreign(['school_id', 'session_id'])->references(['school_id', 'id'])->on('n_game_sessions');
            $t->foreign(['school_id', 'item_id'])->references(['school_id', 'id'])->on('n_game_session_items');
        });
        Schema::create('n_skill_review_schedules', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('student_id');
            $t->foreignId('skill_version_id')->constrained('n_skill_versions');
            $t->unsignedTinyInteger('interval_index')->default(0);
            $t->timestamp('due_at');
            $t->timestamp('last_reviewed_at')->nullable();
            $t->boolean('needs_review_practice')->default(false);
            $t->unique(['school_id', 'student_id', 'skill_version_id'], 'n_review_skill_key');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('n_student_profiles');
            $t->index(['school_id', 'student_id', 'due_at'], 'n_review_due_idx');
        });
        Schema::create('n_stage_overrides', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('assignment_id');
            $t->unsignedBigInteger('student_id');
            $t->foreignId('stage_id')->constrained('n_game_stages');
            $t->unsignedBigInteger('actor_membership_id');
            $t->string('action', 20);
            $t->text('reason');
            $t->timestamp('created_at');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'n_override_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('n_game_recipients');
            $t->foreign(['school_id', 'actor_membership_id'])->references(['school_id', 'id'])->on('n_memberships');
        });
        Schema::create('n_reward_grants', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained('n_schools');
            $t->unsignedBigInteger('student_id');
            $t->unsignedBigInteger('assignment_id');
            $t->foreignId('stage_id')->constrained('n_game_stages');
            $t->unsignedBigInteger('session_id');
            $t->unsignedSmallInteger('stars');
            $t->unsignedSmallInteger('coins');
            $t->unsignedSmallInteger('policy_version');
            $t->timestamp('created_at');
            $t->unique(['school_id', 'student_id', 'assignment_id', 'stage_id'], 'n_reward_stage_once');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'n_reward_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('n_game_recipients');
            $t->foreign(['school_id', 'session_id'], 'n_reward_session_fk')->references(['school_id', 'id'])->on('n_game_sessions');
        });
    }
}
