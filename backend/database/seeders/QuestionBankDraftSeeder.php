<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Imports generated questions as unpublished drafts with traceable sources. */
final class QuestionBankDraftSeeder extends Seeder
{
    private const SYSTEM_CODE = 'ir';

    public function run(): void
    {
        $ownerUserId = DB::table('users')->orderBy('id')->value('id');
        if ($ownerUserId === null || ! DB::getSchemaBuilder()->hasTable('question_version_sources')) {
            return;
        }

        foreach (glob(base_path('database/seeders/data/question-bank/grade-*-*-drafts.json')) ?: [] as $path) {
            $manifestPath = preg_replace('/-drafts\.json$/', '.json', $path);
            if ($manifestPath === null || ! is_file($manifestPath)) {
                continue;
            }
            $drafts = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
            $this->import($drafts, $manifest, (string) $ownerUserId);
        }
    }

    private function import(array $drafts, array $manifest, string $ownerUserId): void
    {
        $subject = DB::table('subjects as s')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->where('g.level', (int) ($drafts['grade'] ?? 0))
            ->where('s.title', (string) ($drafts['subject_title'] ?? ($drafts['subject'] ?? '')))
            ->select('s.id')
            ->first();
        if ($subject === null) {
            return;
        }

        $skillVersions = [];
        foreach (($manifest['skills'] ?? []) as $skill) {
            $skillVersions[(string) $skill['code']] = DB::table('skill_versions as sv')
                ->join('skills as s', 's.id', '=', 'sv.skill_id')
                ->where('s.system_id', DB::table('education_systems')->where('code', self::SYSTEM_CODE)->value('id'))
                ->where('s.subject_id', $subject->id)
                ->where('s.stable_code', (string) $skill['code'])
                ->where('sv.version', 1)
                ->value('sv.id');
        }

        foreach (($drafts['questions'] ?? []) as $question) {
            $skillVersionId = $skillVersions[(string) $question['skill_code']] ?? null;
            if ($skillVersionId === null || DB::table('question_versions')->where('concept_key', $question['concept_key'])->exists()) {
                continue;
            }

            $now = now();
            $questionId = DB::table('questions')->insertGetId([
                'owner_school_id' => null,
                'owner_user_id' => $ownerUserId,
                'system_id' => DB::table('education_systems')->where('code', self::SYSTEM_CODE)->value('id'),
                'subject_id' => $subject->id,
                'scope' => 'global',
                'kind' => (string) $question['kind'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $versionId = DB::table('question_versions')->insertGetId([
                'question_id' => $questionId,
                'version' => 1,
                'prompt_json' => json_encode($question['prompt'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'answer_spec_json' => json_encode($question['answer_spec'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'explanation' => (string) $question['explanation'],
                'difficulty' => (int) $question['difficulty'],
                'expected_time_ms' => (int) ($question['expected_time_ms'] ?? 45000),
                'concept_key' => (string) $question['concept_key'],
                'published_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('question_version_skills')->insert([
                'question_version_id' => $versionId,
                'skill_version_id' => $skillVersionId,
                'weight_bp' => 10000,
            ]);
            $sourceUrl = (string) ($question['source_url'] ?? ($drafts['source_url'] ?? ''));
            DB::table('question_version_sources')->insert([
                'question_version_id' => $versionId,
                'source_kind' => 'official_textbook',
                'source_url' => $sourceUrl,
                'source_url_hash' => hash('sha256', $sourceUrl),
                'source_pages' => json_encode($question['source_pages'] ?? [], JSON_THROW_ON_ERROR),
                'source_title' => (string) ($manifest['book_metadata']['title'] ?? ($drafts['subject_title'] ?? ($drafts['subject'] ?? ''))),
                'review_status' => (string) ($drafts['review_status'] ?? ($drafts['status'] ?? 'draft')),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
