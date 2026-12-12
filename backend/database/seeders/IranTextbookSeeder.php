<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Library\Application\TextbookImporter;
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
                app(TextbookImporter::class)->inventory([$record]);
                $id = DB::table('textbooks')->where($key)->value('id');
                foreach ($classification[$record['id'].'|'.$edition] as $placement) {
                    $grade = DB::table('grades')->where('level', $placement['grade'])->first();
                    $subject = $this->subjectFor($grade->id, $record['title']);
                    if ($subject === null) {
                        continue;
                    }
                    $tracks = $placement['tracks'];
                    if ($tracks === []) {
                        DB::table('textbook_subjects')->insertOrIgnore(['textbook_id' => $id, 'subject_id' => $subject, 'track_id' => null]);
                    }
                    foreach ($tracks as $track) {
                        $group = DB::table('education_groups as eg')->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')->where('eb.stage_id', $grade->stage_id)->where('eb.code', $track['branch'])->where('eg.code', $track['group'])->value('eg.id');
                        DB::table('education_tracks')->updateOrInsert(['group_id' => $group, 'code' => $track['track_code']], ['title' => $track['track_title']]);
                        $trackId = DB::table('education_tracks')->where('group_id', $group)->where('code', $track['track_code'])->value('id');
                        DB::table('grade_track_subjects')->insertOrIgnore(['track_id' => $trackId, 'subject_id' => $subject]);
                        DB::table('textbook_subjects')->insertOrIgnore(['textbook_id' => $id, 'subject_id' => $subject, 'track_id' => $trackId]);
                    }
                }
            }
        });
    }

    private function subjectFor(int|string $gradeId, string $bookTitle): ?int
    {
        $bookKey = $this->normalize($bookTitle);
        $matches = [];
        foreach (DB::table('subjects')->where('grade_id', $gradeId)->get() as $subject) {
            $subjectTitle = (string) $subject->title;
            $subjectKey = $this->normalize($subjectTitle);
            $baseKey = $this->normalize((string) preg_split('/[\(]/u', $subjectTitle, 2)[0]);
            $score = 0;
            if ($bookKey === $subjectKey) {
                $score = 1000;
            } elseif ($bookKey === $baseKey) {
                $score = 900;
            } elseif ($baseKey !== '' && str_starts_with($bookKey, $baseKey)) {
                $score = 700 + mb_strlen($baseKey);
            }
            if ($score > 0) {
                $matches[] = [$score, (int) $subject->id];
            }
        }
        if ($matches === []) {
            return null;
        }
        usort($matches, static fn (array $left, array $right): int => $right[0] <=> $left[0]);

        return $matches[0][1];
    }

    private function normalize(string $value): string
    {
        $value = strtr($value, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه']);
        $value = strtr($value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($value)) ?? '';
    }
}
