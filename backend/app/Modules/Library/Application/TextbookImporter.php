<?php

declare(strict_types=1);

namespace App\Modules\Library\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class TextbookImporter
{
    /** Import reviewed metadata only; no automatic download or publication. */
    public function import(array $records): int
    {
        return DB::transaction(function () use ($records): int {
            $system = DB::table('education_systems')->where('code', 'ir')->value('id');
            foreach ($records as $record) {
                $data = Validator::make($record, [
                    'official_code' => 'required|string|max:80',
                    'edition' => 'required|string|max:30',
                    'title' => 'required|string|max:200',
                    'source_url' => 'required|url:https|max:2048',
                    'published' => 'required|boolean',
                    'placements' => 'required|array|min:1',
                    'placements.*.grade' => 'required|integer|min:1|max:12',
                    'placements.*.subject' => 'required|string|max:100',
                    'placements.*.branch' => 'nullable|string|max:40',
                    'placements.*.group' => 'nullable|string|max:40',
                    'placements.*.track_code' => 'nullable|string|max:80',
                    'placements.*.track_title' => 'nullable|string|max:120',
                ])->validate();
                $key = ['system_id' => $system, 'official_code' => $data['official_code'], 'edition' => $data['edition']];
                DB::table('textbooks')->updateOrInsert($key, ['title' => $data['title'], 'source_url' => $data['source_url'], 'published' => $data['published']]);
                $id = DB::table('textbooks')->where($key)->value('id');
                DB::table('textbook_subjects')->where('textbook_id', $id)->delete();
                foreach ($data['placements'] as $placement) {
                    $grade = DB::table('grades')->where('level', $placement['grade'])->first();
                    if (! $grade || ! $grade->stage_id) {
                        throw new InvalidArgumentException('Unknown stage or grade.');
                    }
                    $track = null;
                    if (! empty($placement['track_code'])) {
                        $group = DB::table('education_groups as eg')->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')
                            ->where('eb.stage_id', $grade->stage_id)->where('eb.code', $placement['branch'] ?? '')->where('eg.code', $placement['group'] ?? '')->value('eg.id');
                        if (! $group || empty($placement['track_title'])) {
                            throw new InvalidArgumentException('Track requires an existing branch/group and reviewed title.');
                        }
                        DB::table('education_tracks')->updateOrInsert(['group_id' => $group, 'code' => $placement['track_code']], ['title' => $placement['track_title']]);
                        $track = DB::table('education_tracks')->where('group_id', $group)->where('code', $placement['track_code'])->value('id');
                    } elseif ((int) $placement['grade'] >= 10) {
                        throw new InvalidArgumentException('Upper-secondary books require explicit track placements, including shared books.');
                    }
                    DB::table('subjects')->insertOrIgnore(['grade_id' => $grade->id, 'title' => $placement['subject']]);
                    $subject = DB::table('subjects')->where('grade_id', $grade->id)->where('title', $placement['subject'])->value('id');
                    if ($track !== null) {
                        DB::table('grade_track_subjects')->insertOrIgnore(['track_id' => $track, 'subject_id' => $subject]);
                    }
                    DB::table('textbook_subjects')->updateOrInsert(['textbook_id' => $id, 'subject_id' => $subject, 'track_id' => $track], []);
                }
            }

            return count($records);
        });
    }
}
