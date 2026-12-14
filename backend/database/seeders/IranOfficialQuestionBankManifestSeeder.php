<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Imports reviewed curriculum manifests without replacing the generic
 * fallback skills used by subjects that have not been mapped yet.
 */
final class IranOfficialQuestionBankManifestSeeder extends Seeder
{
    private const SYSTEM_CODE = 'ir';

    private const CURRICULUM_TITLE = 'نقشه محتوایی مهارت‌های درسی ایران — منابع رسمی رشد';

    public function run(): void
    {
        $system = DB::table('education_systems')->where('code', self::SYSTEM_CODE)->first();
        if ($system === null) {
            return;
        }

        $curriculum = DB::table('curriculum_versions')
            ->where('system_id', $system->id)
            ->where('title', self::CURRICULUM_TITLE)
            ->first();
        if ($curriculum === null) {
            return;
        }

        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-math.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-science.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-persian.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-writing.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-social.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-thinking.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-hadyeh.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-quran.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-art.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-pe.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-technology.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-payam.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-religion.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-arabic.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-english.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-lifestyle.json')) ?: [] as $path) {
            $this->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (string) $system->id, (string) $curriculum->id);
        }
    }

    private function import(array $manifest, string $systemId, string $curriculumId): void
    {
        $gradeLevel = (int) ($manifest['grade'] ?? 0);
        $gradeTitle = (string) ($manifest['grade_title'] ?? '');
        $subjectTitle = (string) ($manifest['subject_title'] ?? ($manifest['subject'] ?? ''));
        $subject = DB::table('subjects as s')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->where('g.level', $gradeLevel)
            ->where('s.title', $subjectTitle)
            ->select('s.id', 'g.title as grade_title')
            ->first();
        if ($subject === null) {
            return;
        }
        $gradeTitle = (string) $subject->grade_title;

        DB::transaction(function () use ($manifest, $systemId, $curriculumId, $subject, $gradeTitle, $subjectTitle): void {
            $gradeNode = $this->node($curriculumId, null, 'grade', $gradeTitle, 0);
            $subjectNode = $this->node($curriculumId, $gradeNode, 'subject', $subjectTitle, 0);
            $skillVersions = [];

            foreach (($manifest['skills'] ?? []) as $position => $skill) {
                $stableCode = (string) $skill['code'];
                DB::table('skills')->updateOrInsert(
                    ['system_id' => $systemId, 'subject_id' => $subject->id, 'stable_code' => $stableCode],
                    ['system_id' => $systemId, 'subject_id' => $subject->id, 'stable_code' => $stableCode]
                );
                $skillId = DB::table('skills')->where('system_id', $systemId)->where('subject_id', $subject->id)->where('stable_code', $stableCode)->value('id');
                DB::table('skill_versions')->updateOrInsert(
                    ['skill_id' => $skillId, 'version' => 1],
                    [
                        'skill_id' => $skillId,
                        'version' => 1,
                        'title' => (string) $skill['title'],
                        'definition' => 'مهارت استخراج‌شده از نقشه اهداف و محتوای رسمی؛ منبع: '.($manifest['objectives_source_url'] ?? ''),
                        'expected_time_ms' => null,
                    ]
                );
                $skillVersions[$stableCode] = (string) DB::table('skill_versions')->where('skill_id', $skillId)->where('version', 1)->value('id');
            }

            foreach (($manifest['chapters'] ?? $manifest['lessons'] ?? []) as $chapterPosition => $chapter) {
                $chapterNode = $this->node($curriculumId, $subjectNode, 'chapter', (string) $chapter['title'], (int) $chapterPosition);
                foreach (($chapter['skill_codes'] ?? []) as $skillCode) {
                    if (! isset($skillVersions[$skillCode])) {
                        continue;
                    }
                    $this->node($curriculumId, $chapterNode, 'skill', (string) $skillCode, (int) $chapterPosition, $skillVersions[$skillCode]);
                }
            }
        });
    }

    private function node(string $versionId, ?string $parentId, string $kind, string $title, int $position, ?string $skillVersionId = null): string
    {
        $query = DB::table('curriculum_nodes')->where('version_id', $versionId)->where('kind', $kind)->where('title', $title);
        $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
        if ($skillVersionId !== null) {
            $query->where('skill_version_id', $skillVersionId);
        }
        $existing = $query->first();
        if ($existing !== null) {
            return (string) $existing->id;
        }

        return (string) DB::table('curriculum_nodes')->insertGetId([
            'version_id' => $versionId,
            'parent_id' => $parentId,
            'kind' => $kind,
            'title' => $title,
            'position' => $position,
            'skill_version_id' => $skillVersionId,
        ]);
    }
}
