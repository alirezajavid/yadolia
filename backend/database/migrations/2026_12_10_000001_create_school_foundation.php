<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->string('name', 120);
            $t->string('slug', 80)->unique();
            $t->boolean('active')->default(true);
            $t->string('student_auth_mode', 20)->default('link_only');
            $t->unsignedInteger('student_auth_epoch')->default(1);
            $t->json('branding')->nullable();
            $t->timestamps();
        });
        Schema::create('memberships', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->foreignUlid('user_id')->constrained('users');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'user_id']);
        });
        Schema::create('membership_roles', function (Blueprint $t): void {
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('membership_id');
            $t->string('role', 20);
            $t->primary(['membership_id', 'role']);
            $t->foreign(['school_id', 'membership_id'])->references(['school_id', 'id'])->on('memberships');
        });
        Schema::create('subscription_plans', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->string('key', 80)->unique();
            $t->string('title', 120);
            $t->string('kind', 20);
            $t->unsignedInteger('max_classrooms')->nullable();
            $t->unsignedInteger('max_students_per_classroom')->nullable();
            $t->timestamps();
        });
        Schema::create('school_subscriptions', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->foreignUlid('plan_id')->constrained('subscription_plans');
            $t->string('state', 20);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->foreignUlid('activated_by')->constrained('users');
            $t->timestamps();
            $t->index(['school_id', 'ended_at']);
        });
        Schema::create('academic_years', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->string('title', 80);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'title']);
        });
        Schema::create('grades', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->unsignedTinyInteger('level')->unique();
            $t->string('title', 80);
        });
        Schema::create('subjects', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('grade_id')->constrained('grades');
            $t->string('title', 100);
            $t->unique(['grade_id', 'title']);
        });
        Schema::create('classrooms', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('academic_year_id');
            $t->foreignUlid('grade_id')->constrained('grades');
            $t->string('name', 100);
            $t->string('state', 20)->default('active');
            $t->timestamps();
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'academic_year_id', 'name']);
            $t->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $t->index(['school_id', 'state']);
        });
        Schema::create('classroom_subjects', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('classroom_id');
            $t->foreignUlid('subject_id')->constrained('subjects');
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'classroom_id', 'subject_id']);
            $t->foreign(['school_id', 'classroom_id'])->references(['school_id', 'id'])->on('classrooms');
        });
        Schema::create('teacher_assignments', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('teacher_membership_id');
            $t->ulid('classroom_subject_id');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->foreign(['school_id', 'teacher_membership_id'])->references(['school_id', 'id'])->on('memberships');
            $t->foreign(['school_id', 'classroom_subject_id'])->references(['school_id', 'id'])->on('classroom_subjects');
            $t->index(['school_id', 'teacher_membership_id', 'ends_at'], 'teacher_assignments_scope_idx');
        });
        Schema::create('student_profiles', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('membership_id');
            $t->string('display_name', 120);
            $t->boolean('active')->default(true);
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'membership_id']);
            $t->foreign(['school_id', 'membership_id'])->references(['school_id', 'id'])->on('memberships');
        });
        Schema::create('enrollments', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('student_id');
            $t->ulid('classroom_id');
            $t->timestamp('joined_at');
            $t->timestamp('left_at')->nullable();
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('student_profiles');
            $t->foreign(['school_id', 'classroom_id'])->references(['school_id', 'id'])->on('classrooms');
            $t->index(['school_id', 'classroom_id', 'left_at']);
        });
        Schema::create('student_access_grants', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('student_id');
            $t->ulid('issued_by_membership_id');
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('student_profiles');
            $t->foreign(['school_id', 'issued_by_membership_id'])->references(['school_id', 'id'])->on('memberships');
        });
        Schema::create('account_invitations', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('membership_id');
            $t->string('role', 20);
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('redeemed_at')->nullable();
            $t->foreign(['school_id', 'membership_id'])->references(['school_id', 'id'])->on('memberships');
        });
        Schema::create('parent_links', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('parent_membership_id');
            $t->ulid('student_id');
            $t->foreignUlid('verified_by_user_id')->constrained('users');
            $t->timestamp('verified_at');
            $t->timestamp('revoked_at')->nullable();
            $t->foreign(['school_id', 'parent_membership_id'])->references(['school_id', 'id'])->on('memberships');
            $t->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('student_profiles');
            $t->index(['school_id', 'parent_membership_id', 'revoked_at']);
        });
        Schema::create('audit_logs', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->nullable()->constrained('schools');
            $t->foreignUlid('actor_id')->constrained('users');
            $t->string('action', 80);
            $t->json('redacted_diff')->nullable();
            $t->ulid('entity_id');
            $t->timestamp('created_at');
        });
        Schema::create('school_access_requests', function (Blueprint $t): void {
            $t->ulid('id')->primary();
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
    }

    public function down(): void
    {
        foreach (['school_access_requests', 'audit_logs', 'parent_links', 'account_invitations', 'student_access_grants', 'enrollments', 'student_profiles', 'teacher_assignments', 'classroom_subjects', 'classrooms', 'subjects', 'grades', 'academic_years', 'school_subscriptions', 'subscription_plans', 'membership_roles', 'memberships', 'schools'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
