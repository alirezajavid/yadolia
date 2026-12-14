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

    expect(DB::table('questions')->where('scope', 'global')->count())->toBe(2715)
        ->and(DB::table('questions')->whereNull('system_id')->count())->toBe(0)
        ->and(DB::table('questions')->whereNull('subject_id')->count())->toBe(0)
        ->and(DB::table('skills')->whereNull('subject_id')->count())->toBe(0)
        ->and(DB::table('questions as q')->join('subjects as s', 's.id', '=', 'q.subject_id')->count())->toBe(2715)
        ->and(DB::table('question_versions')->whereNotNull('published_at')->count())->toBe(15)
        ->and(DB::table('question_versions')->whereNull('published_at')->count())->toBe(2700)
        ->and(DB::table('question_version_skills')->count())->toBe(2715)
        ->and(DB::table('question_version_sources')->where('review_status', 'draft')->count())->toBe(2700)
        ->and(DB::table('skills')->whereIn('stable_code', ['g2-math-s01', 'g2-math-s02', 'g2-math-s03', 'g2-math-s04', 'g2-math-s05', 'g2-math-s06'])->count())->toBe(6)
        ->and(DB::table('skills')->whereIn('stable_code', ['g2-science-s01', 'g2-science-s02', 'g2-science-s03', 'g2-science-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g2-persian-s01', 'g2-persian-s02', 'g2-persian-s03', 'g2-persian-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g2-hadyeh-s01', 'g2-hadyeh-s02', 'g2-hadyeh-s03', 'g2-hadyeh-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g2-quran-s01', 'g2-quran-s02', 'g2-quran-s03', 'g2-quran-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g3-math-s01', 'g3-math-s02', 'g3-math-s03', 'g3-math-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g3-science-s01', 'g3-science-s02', 'g3-science-s03', 'g3-science-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g4-math-s01', 'g4-math-s02', 'g4-math-s03', 'g4-math-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g4-science-s01', 'g4-science-s02', 'g4-science-s03', 'g4-science-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g4-persian-s01', 'g4-persian-s02', 'g4-persian-s03', 'g4-persian-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g4-hadyeh-s01', 'g4-hadyeh-s02', 'g4-hadyeh-s03', 'g4-hadyeh-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g5-math-s01', 'g5-math-s02', 'g5-math-s03', 'g5-math-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g5-science-s01', 'g5-science-s02', 'g5-science-s03', 'g5-science-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g5-persian-s01', 'g5-persian-s02', 'g5-persian-s03', 'g5-persian-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g5-hadyeh-s01', 'g5-hadyeh-s02', 'g5-hadyeh-s03', 'g5-hadyeh-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g5-quran-s01', 'g5-quran-s02', 'g5-quran-s03', 'g5-quran-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-science-s01', 'g6-science-s02', 'g6-science-s03', 'g6-science-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-writing-s01', 'g6-writing-s02', 'g6-writing-s03', 'g6-writing-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-social-s01', 'g6-social-s02', 'g6-social-s03', 'g6-social-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-thinking-s01', 'g6-thinking-s02', 'g6-thinking-s03', 'g6-thinking-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-math-s01', 'g6-math-s02', 'g6-math-s03', 'g6-math-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-persian-s01', 'g6-persian-s02', 'g6-persian-s03', 'g6-persian-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-hadyeh-s01', 'g6-hadyeh-s02', 'g6-hadyeh-s03', 'g6-hadyeh-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g6-quran-s01', 'g6-quran-s02', 'g6-quran-s03', 'g6-quran-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g3-persian-s01', 'g3-persian-s02', 'g3-persian-s03', 'g3-persian-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g3-quran-s01', 'g3-quran-s02', 'g3-quran-s03', 'g3-quran-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g3-hadyeh-s01', 'g3-hadyeh-s02', 'g3-hadyeh-s03', 'g3-hadyeh-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g3-writing-s01', 'g3-writing-s02', 'g3-writing-s03', 'g3-writing-s04'])->count())->toBe(4)
        ->and(DB::table('skills')->whereIn('stable_code', ['g3-social-s01', 'g3-social-s02', 'g3-social-s03', 'g3-social-s04'])->count())->toBe(4)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->whereIn('title', ['عدد و رقم', 'آمار و نمودار'])->count())->toBe(2)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->whereIn('title', ['زنگ علوم (گردش در باغ)', 'از گذشته تا آینده (نان)'])->count())->toBe(2)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->whereIn('title', ['کتابخانهٔ کلاس ما', 'مثل دانشمندان'])->count())->toBe(2)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->whereIn('title', ['هدیه‌های خدا', 'کنار سفره'])->count())->toBe(2)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->whereIn('title', ['الف کوچک و سکون', 'سورهٔ قدر'])->count())->toBe(2)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->whereIn('title', ['الگوها', 'ضرب عددها'])->count())->toBe(2)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'زنگ علوم')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'از گذشته تا آینده')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'اعداد و الگوها')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'آمار و احتمال')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'زیستگاه')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'آفرینش')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'علم و عمل')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->whereIn('title', ['دانه‌ای که نمی‌خواست بروید!', 'خداجون از تو ممنونم'])->count())->toBe(2)
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'عددنویسی و الگوها')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'خاک باارزش')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'جنگل برای کیست؟')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'نام‌آوران')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'دوستان ما')->exists())->toBeTrue()
        ->and(DB::table('curriculum_nodes')->where('kind', 'chapter')->where('title', 'پروژهٔ پژوهشی')->exists())->toBeTrue()
        ->and(DB::table('question_version_sources')->where('review_status', 'draft')->whereNotNull('source_pages')->count())->toBe(2700)
        ->and(DB::table('curriculum_versions')->where('title', 'کتاب‌های درسی و نمونه‌سؤال‌های پایه اول و دوم')->whereNotNull('published_at')->count())->toBe(1);

    $this->seed();

    expect(DB::table('questions')->where('scope', 'global')->count())->toBe(2715)
        ->and(DB::table('questions')->whereNull('subject_id')->count())->toBe(0)
        ->and(DB::table('question_versions')->whereNotNull('published_at')->count())->toBe(15)
        ->and(DB::table('question_versions')->whereNull('published_at')->count())->toBe(2700)
        ->and(DB::table('question_version_skills as qvs')
            ->join('skill_versions as sv', 'sv.id', '=', 'qvs.skill_version_id')
            ->join('skills', 'skills.id', '=', 'sv.skill_id')
            ->where('skills.stable_code', 'like', 'g7-%')
            ->select('skills.stable_code')
            ->groupBy('skills.stable_code')
            ->get()->count())->toBe(56)
        ->and(DB::table('question_version_skills as qvs')
            ->join('skill_versions as sv', 'sv.id', '=', 'qvs.skill_version_id')
            ->join('skills', 'skills.id', '=', 'sv.skill_id')
            ->where('skills.stable_code', 'like', 'g7-%')
            ->selectRaw('count(*) as total')
            ->groupBy('skills.stable_code')
            ->pluck('total')->map(fn ($total): int => (int) $total)->min())->toBe(15)
        ->and(DB::table('question_version_skills as qvs')
            ->join('skill_versions as sv', 'sv.id', '=', 'qvs.skill_version_id')
            ->join('skills', 'skills.id', '=', 'sv.skill_id')
            ->where('skills.stable_code', 'like', 'g7-%')
            ->selectRaw('count(*) as total')
            ->groupBy('skills.stable_code')
            ->pluck('total')->map(fn ($total): int => (int) $total)->max())->toBe(15)
        ->and(DB::table('question_versions')->where('concept_key', 'pdf-1623563468-4e803-hadyeh-q001')->value('difficulty'))->toBe(1);
});

it('does not fail the base catalog seed when no user exists yet', function (): void {
    app(QuestionBankSeedSeeder::class)->run();

    expect(DB::table('questions')->count())->toBe(0)
        ->and(DB::table('curriculum_versions')->count())->toBe(0);
});
