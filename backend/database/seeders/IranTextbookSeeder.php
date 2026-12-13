<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class IranTextbookSeeder extends Seeder
{
    public function run(): void
    {
        $manifest = json_decode(file_get_contents(__DIR__.'/data/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $classification = json_decode(file_get_contents(__DIR__.'/data/textbook-classification.json'), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($manifest, $classification): void {
            $system = DB::table('education_systems')->where('code', 'ir')->value('id');
            foreach ($manifest as $record) {
                $edition = substr($record['year'], -9);
                $key = ['system_id' => $system, 'official_code' => $record['id'], 'edition' => $edition];
                if (DB::table('textbooks')->where($key)->exists()) {
                    continue; // Never undo administrator edits or removals.
                }
                $classified = [];
                foreach ($classification[$record['id'].'|'.$edition] as $placement) {
                    $grade = DB::table('grades')->where('level', $placement['grade'])->first();
                    $subject = $this->subjectFor($grade->id, $record['title']);
                    if ($subject === null) {
                        continue;
                    }
                    $trackIds = [];
                    $tracks = $placement['tracks'];
                    foreach ($tracks as $track) {
                        $group = DB::table('education_groups as eg')->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')->where('eb.stage_id', $grade->stage_id)->where('eb.code', $track['branch'])->where('eg.code', $track['group'])->value('eg.id');
                        DB::table('education_tracks')->updateOrInsert(['group_id' => $group, 'code' => $track['track_code']], ['title' => $track['track_title']]);
                        $trackId = DB::table('education_tracks')->where('group_id', $group)->where('code', $track['track_code'])->value('id');
                        DB::table('grade_track_subjects')->insertOrIgnore(['track_id' => $trackId, 'subject_id' => $subject]);
                        $trackIds[] = (int) $trackId;
                    }
                    $classified[] = ['subject_id' => (int) $subject, 'track_ids' => array_values(array_unique($trackIds))];
                }
                foreach ($classified as $assignment) {
                    $id = DB::table('textbooks')->insertGetId([
                        ...$key,
                        'subject_id' => $assignment['subject_id'],
                        'title' => $record['title'],
                        'source_url' => $record['files'][0]['source_url'],
                        'storage_path' => $record['files'][0]['local_path'],
                        'published' => false,
                        'source_metadata' => json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                    foreach ($assignment['track_ids'] as $trackId) {
                        DB::table('textbook_tracks')->insertOrIgnore(['textbook_id' => $id, 'track_id' => $trackId]);
                    }
                }
            }
        });
    }

    private function subjectFor(int|string $gradeId, string $bookTitle): ?int
    {
        $bookTitle = $this->canonicalSubjectTitle($bookTitle);
        $standardTitle = $this->standardAlias($gradeId, $bookTitle);
        if ($standardTitle !== null) {
            $standardId = DB::table('subjects')->where('grade_id', $gradeId)->where('title', $standardTitle)->value('id');
            if ($standardId !== null) {
                return (int) $standardId;
            }
        }
        $bookKey = $this->normalize($bookTitle);
        $matches = [];
        foreach (DB::table('subjects')->where('grade_id', $gradeId)->get() as $subject) {
            $subjectTitle = (string) $subject->title;
            $subjectKey = $this->normalize($subjectTitle);
            $subjectCoreKey = preg_replace('/^زبان/u', '', $subjectKey) ?? $subjectKey;
            $baseKey = $this->normalize((string) preg_split('/[\(]/u', $subjectTitle, 2)[0]);
            $score = 0;
            if ($bookKey === $subjectKey) {
                $score = 1000;
            } elseif ($bookKey === $baseKey || $bookKey === $subjectCoreKey) {
                $score = 900;
            } elseif ($baseKey !== '' && str_starts_with($bookKey, $baseKey)) {
                $score = 700 + mb_strlen($baseKey);
            }
            if ($score > 0) {
                $matches[] = [$score, (int) $subject->id];
            }
        }
        if ($matches === []) {
            if ($bookTitle === '') {
                return null;
            }
            DB::table('subjects')->insertOrIgnore(['grade_id' => $gradeId, 'title' => mb_substr($bookTitle, 0, 100)]);

            return (int) DB::table('subjects')->where('grade_id', $gradeId)->where('title', mb_substr($bookTitle, 0, 100))->value('id');
        }
        usort($matches, static fn (array $left, array $right): int => $right[0] <=> $left[0]);

        return $matches[0][1];
    }

    private function standardAlias(int|string $gradeId, string $title): ?string
    {
        $level = (int) DB::table('grades')->where('id', $gradeId)->value('level');
        if ($level <= 6) {
            return match (true) {
                str_contains($title, 'قرآن') => 'آموزش قرآن',
                str_contains($title, 'هدیه') || str_contains($title, 'دوستم خدا') => 'هدیه‌های آسمان',
                str_contains($title, 'حرکت') || str_contains($title, 'بازی') => 'تربیت بدنی',
                str_contains($title, 'جهان') => 'علوم تجربی',
                str_contains($title, 'علوم') => 'علوم تجربی',
                str_contains($title, 'نگارش') || str_contains($title, 'خط تحریری') => 'نگارش فارسی',
                str_contains($title, 'فارسی') => 'فارسی',
                str_contains($title, 'ریاضی') => 'ریاضی',
                str_contains($title, 'هنر') => 'هنر',
                default => null,
            };
        }
        if ($level >= 7 && $level <= 9) {
            return match (true) {
                str_contains($title, 'انگلیسی') => 'زبان انگلیسی',
                str_contains($title, 'قرآن') => 'آموزش قرآن',
                str_contains($title, 'پیام') || str_contains($title, 'از من تا خدا') => 'پیام‌های آسمان',
                str_contains($title, 'عربی') => 'عربی',
                str_contains($title, 'نگارش') => 'نگارش',
                str_contains($title, 'فارسی') => 'فارسی',
                str_contains($title, 'ریاضی') => 'ریاضی',
                str_contains($title, 'علوم') => 'علوم تجربی',
                default => null,
            };
        }

        return null;
    }

    private function canonicalSubjectTitle(string $title): string
    {
        $title = preg_replace('/^(کتاب\s+(?:کار|معلم)|ضمیمه|همراه\s+هنرجو\s*[-–—]?\s*)/u', '', trim($title)) ?? trim($title);
        $title = preg_replace('/\s*[-–—]\s*ویژه.*$/u', '', $title) ?? $title;
        $title = preg_replace('/\s*\((?:اجرای\s+آزمایشی|جلد[^)]*)\)/u', '', $title) ?? $title;

        return trim($title);
    }

    private function normalize(string $value): string
    {
        $value = strtr($value, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه']);
        $value = strtr($value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($value)) ?? '';
    }
}
