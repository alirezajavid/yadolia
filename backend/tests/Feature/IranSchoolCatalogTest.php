<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('seeds all Iranian school grades and grade-specific subjects', function (): void {
    $this->seed();

    expect(DB::table('grades')->orderBy('level')->pluck('level')->all())->toEqual(range(1, 12));
    $subjects = fn (int $level) => DB::table('subjects')
        ->join('grades', 'grades.id', '=', 'subjects.grade_id')
        ->where('grades.level', $level)->pluck('subjects.title')->all();

    expect($subjects(1))->toContain('ریاضی', 'فارسی', 'هنر', 'تربیت بدنی')->not->toContain('مطالعات اجتماعی');
    expect($subjects(4))->toContain('هدیه‌های آسمان', 'نگارش فارسی', 'مطالعات اجتماعی');
    expect($subjects(6))->toContain('تفکر و پژوهش', 'کار و فناوری');
    expect($subjects(7))->toContain('زبان انگلیسی', 'تفکر و سبک زندگی')->not->toContain('آمادگی دفاعی');
    expect($subjects(9))->toContain('آمادگی دفاعی')->not->toContain('تفکر و سبک زندگی');
    expect($subjects(10))->toContain('هندسه ۱', 'زیست‌شناسی ۱', 'منطق', 'علوم و معارف قرآنی ۱', 'الزامات محیط کار');
    expect($subjects(11))->toContain('حسابان ۱', 'روان‌شناسی', 'زمین‌شناسی', 'کاربرد فناوری‌های نوین');
    expect($subjects(12))->toContain('ریاضیات گسسته', 'زیست‌شناسی ۳', 'فلسفه ۲', 'اخلاق حرفه‌ای');
    $gradeTwo = $subjects(2);
    sort($gradeTwo);
    $expectedGradeTwo = ['آموزش قرآن', 'تربیت بدنی', 'ریاضی', 'علوم تجربی', 'فارسی', 'نگارش فارسی', 'هنر', 'هدیه‌های آسمان'];
    sort($expectedGradeTwo);
    expect($gradeTwo)->toBe($expectedGradeTwo);

    foreach (range(1, 12) as $level) {
        expect($subjects($level))->not->toBeEmpty();
    }
});

it('preserves existing identifiers and custom catalog data on repeated deployments', function (): void {
    $legacyGrade = (string) DB::table('grades')->insertGetId(['level' => 4, 'title' => 'پایه 4']);
    $customGrade = (string) DB::table('grades')->insertGetId(['level' => 5, 'title' => 'عنوان سفارشی پنجم']);
    $existingSubject = (string) DB::table('subjects')->insertGetId(['grade_id' => $legacyGrade, 'title' => 'ریاضی']);
    $customSubject = (string) DB::table('subjects')->insertGetId(['grade_id' => $legacyGrade, 'title' => 'درس سفارشی']);

    $this->seed();
    $grades = DB::table('grades')->orderBy('id')->get()->toArray();
    $subjects = DB::table('subjects')->orderBy('id')->get()->toArray();
    $this->seed();

    expect(DB::table('grades')->orderBy('id')->get()->toArray())->toEqual($grades);
    expect(DB::table('subjects')->orderBy('id')->get()->toArray())->toEqual($subjects);
    $this->assertDatabaseHas('grades', ['id' => $legacyGrade, 'title' => 'پایه چهارم ابتدایی']);
    $this->assertDatabaseHas('grades', ['id' => $customGrade, 'title' => 'عنوان سفارشی پنجم']);
    $this->assertDatabaseHas('subjects', ['id' => $existingSubject, 'grade_id' => $legacyGrade, 'title' => 'ریاضی']);
    $this->assertDatabaseHas('subjects', ['id' => $customSubject, 'grade_id' => $legacyGrade, 'title' => 'درس سفارشی']);
});

it('seeds repeatable skills for every catalog subject and publishes the source map', function (): void {
    $this->seed();
    $subjects = DB::table('subjects')->count();
    $subjectsWithSkills = DB::table('skills')->select('subject_id')->distinct()->get()->count();

    expect($subjectsWithSkills)->toBe($subjects);
    expect(DB::table('skills')->count())->toBeGreaterThan($subjects);
    expect(DB::table('curriculum_versions')->where('title', 'نقشه محتوایی مهارت‌های درسی ایران — منابع رسمی رشد')->whereNotNull('published_at')->exists())->toBeTrue();

    $before = DB::table('skills')->count();
    $this->seed(IranSkillCatalogSeeder::class);
    expect(DB::table('skills')->count())->toBe($before);
});
