<?php

declare(strict_types=1);

use Database\Seeders\QuestionBankSeedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('seeds the attached primary and second-grade questions as published global items', function (): void {
    DB::table('users')->insert([
        'name' => 'Seed owner',
        'username' => 'seed-owner',
        'active' => true,
        'super_admin' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->seed();

    expect(DB::table('questions')->where('scope', 'global')->count())->toBe(15)
        ->and(DB::table('questions')->whereNull('system_id')->count())->toBe(0)
        ->and(DB::table('questions')->whereNull('subject_id')->count())->toBe(0)
        ->and(DB::table('skills')->whereNull('subject_id')->count())->toBe(0)
        ->and(DB::table('questions as q')->join('subjects as s', 's.id', '=', 'q.subject_id')->count())->toBe(15)
        ->and(DB::table('question_versions')->whereNotNull('published_at')->count())->toBe(15)
        ->and(DB::table('question_version_skills')->count())->toBe(15)
        ->and(DB::table('curriculum_versions')->where('title', 'کتاب‌های درسی و نمونه‌سؤال‌های پایه اول و دوم')->whereNotNull('published_at')->count())->toBe(1);

    $this->seed();

    expect(DB::table('questions')->where('scope', 'global')->count())->toBe(15)
        ->and(DB::table('questions')->whereNull('subject_id')->count())->toBe(0)
        ->and(DB::table('question_versions')->whereNotNull('published_at')->count())->toBe(15)
        ->and(DB::table('question_versions')->where('concept_key', 'pdf-1623563468-4e803-hadyeh-q001')->value('difficulty'))->toBe(1);
});

it('does not fail the base catalog seed when no user exists yet', function (): void {
    app(QuestionBankSeedSeeder::class)->run();

    expect(DB::table('questions')->count())->toBe(0)
        ->and(DB::table('curriculum_versions')->count())->toBe(0);
});
