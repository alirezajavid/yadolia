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
                    DB::table('subjects')->insertOrIgnore(['grade_id' => $grade->id, 'title' => $record['title']]);
                    $subject = DB::table('subjects')->where('grade_id', $grade->id)->where('title', $record['title'])->value('id');
                    $tracks = $placement['tracks'];
                    if ($tracks === []) {
                        DB::table('textbook_subjects')->insert(['textbook_id' => $id, 'subject_id' => $subject, 'track_id' => null]);
                    }
                    foreach ($tracks as $track) {
                        $group = DB::table('education_groups as eg')->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')->where('eb.stage_id', $grade->stage_id)->where('eb.code', $track['branch'])->where('eg.code', $track['group'])->value('eg.id');
                        DB::table('education_tracks')->updateOrInsert(['group_id' => $group, 'code' => $track['track_code']], ['title' => $track['track_title']]);
                        $trackId = DB::table('education_tracks')->where('group_id', $group)->where('code', $track['track_code'])->value('id');
                        DB::table('grade_track_subjects')->insertOrIgnore(['track_id' => $trackId, 'subject_id' => $subject]);
                        DB::table('textbook_subjects')->insert(['textbook_id' => $id, 'subject_id' => $subject, 'track_id' => $trackId]);
                    }
                }
            }
        });
    }
}
