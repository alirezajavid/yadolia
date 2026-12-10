<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('education_systems', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->string('code', 80)->unique();
            $t->string('title', 120);
            $t->string('locale', 10);
        });
        Schema::create('curriculum_versions', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('system_id')->constrained('education_systems');
            $t->unsignedInteger('version');
            $t->string('title', 120);
            $t->timestamp('published_at')->nullable();
            $t->unique(['system_id', 'version']);
        });
        Schema::create('skills', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('system_id')->constrained('education_systems');
            $t->string('stable_code', 120);
            $t->unique(['system_id', 'stable_code']);
        });
        Schema::create('skill_versions', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('skill_id')->constrained('skills');
            $t->unsignedInteger('version');
            $t->string('title', 120);
            $t->text('definition')->nullable();
            $t->unsignedInteger('expected_time_ms')->nullable();
            $t->unique(['skill_id', 'version']);
        });
        Schema::create('curriculum_nodes', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('version_id')->constrained('curriculum_versions');
            $t->ulid('parent_id')->nullable();
            $t->string('kind', 20);
            $t->string('title', 120);
            $t->unsignedInteger('position')->default(0);
            $t->foreignUlid('skill_version_id')->nullable()->constrained('skill_versions');
            $t->unique(['version_id', 'id']);
            $t->foreign(['version_id', 'parent_id'])->references(['version_id', 'id'])->on('curriculum_nodes');
        });
        Schema::create('questions', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('owner_school_id')->nullable()->constrained('schools');
            $t->foreignUlid('owner_user_id')->constrained('users');
            $t->string('scope', 20);
            $t->string('kind', 30);
            $t->timestamps();
        });
        Schema::create('question_versions', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('question_id')->constrained('questions');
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
        Schema::create('question_version_skills', function (Blueprint $t): void {
            $t->foreignUlid('question_version_id')->constrained('question_versions');
            $t->foreignUlid('skill_version_id')->constrained('skill_versions');
            $t->unsignedSmallInteger('weight_bp');
            $t->primary(['question_version_id', 'skill_version_id'], 'question_skill_pk');
        });
    }

    public function down(): void
    {
        foreach (['question_version_skills', 'question_versions', 'questions', 'curriculum_nodes', 'skill_versions', 'skills', 'curriculum_versions', 'education_systems'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
