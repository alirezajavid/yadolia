<?php

declare(strict_types=1);

namespace App\Modules\Library\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class TextbookImporter
{
    /** Preserve upstream inventory without inferring subject or track membership. */
    public function inventory(array $records): int
    {
        return DB::transaction(function () use ($records): int {
            $system = DB::table('education_systems')->where('code', 'ir')->value('id');
            foreach ($records as $record) {
                $data = Validator::make($record, [
                    'id' => 'required|string|max:80',
                    'title' => 'required|string|max:200',
                    'year' => 'required|string|max:60',
                    'grades' => 'required|array|min:1',
                    'grades.*' => ['required', 'regex:/^(0?[1-9]|1[0-2])$/D'],
                    'files' => 'required|array|min:1',
                    'files.*.source_url' => 'required|url:http,https|max:2048',
                    'files.*.local_path' => 'required|string|max:255',
                    'files.*.downloaded' => 'required|boolean',
                ])->validate();
                if (! preg_match('/([0-9]{4}-[0-9]{4})$/D', $data['year'], $year)) {
                    throw new InvalidArgumentException('Invalid academic year.');
                }
                $key = ['system_id' => $system, 'official_code' => $data['id'], 'edition' => $year[1]];
                if (! DB::table('textbooks')->where($key)->exists()) {
                    DB::table('textbooks')->insert([...$key, 'title' => $data['title'],
                        'source_url' => $data['files'][0]['source_url'], 'storage_path' => $data['files'][0]['local_path'], 'published' => false]);
                }
                DB::table('textbooks')->where($key)->whereNull('storage_path')->update(['storage_path' => $data['files'][0]['local_path']]);
                DB::table('textbooks')->where($key)->update([
                    'source_metadata' => json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }

            return count($records);
        });
    }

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
                    'placements' => 'required|array|size:1',
                    'placements.0.subject_id' => 'required|integer|exists:subjects,id',
                    'placements.0.track_ids' => 'nullable|array',
                    'placements.0.track_ids.*' => 'integer|exists:education_tracks,id',
                    'placements.0.track_id' => 'nullable|integer|exists:education_tracks,id',
                ])->validate();
                $key = ['system_id' => $system, 'official_code' => $data['official_code'], 'edition' => $data['edition']];
                $placement = $data['placements'][0];
                $subject = DB::table('subjects as s')->join('grades as g', 'g.id', '=', 's.grade_id')
                    ->where('s.id', $placement['subject_id'])->select('s.id', 'g.id as grade_id', 'g.stage_id', 'g.level')->first();
                if (! $subject) {
                    throw new InvalidArgumentException('Unknown subject or grade.');
                }
                $trackIds = array_values(array_unique(array_map('intval', $placement['track_ids'] ?? [])));
                if (isset($placement['track_id']) && $placement['track_id'] !== null) {
                    $trackIds[] = (int) $placement['track_id'];
                    $trackIds = array_values(array_unique($trackIds));
                }
                if ($subject->level >= 10 && $trackIds === []) {
                    throw new InvalidArgumentException('Upper-secondary books require explicit track placements.');
                }
                if ($subject->level < 10 && $trackIds !== []) {
                    throw new InvalidArgumentException('Primary and lower-secondary books cannot have track placements.');
                }
                foreach ($trackIds as $trackId) {
                    $track = DB::table('education_tracks as et')->join('education_groups as eg', 'eg.id', '=', 'et.group_id')
                        ->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')->where('et.id', $trackId)->where('eb.stage_id', $subject->stage_id)->first();
                    if (! $track || ! DB::table('grade_track_subjects')->where('track_id', $trackId)->where('subject_id', $subject->id)->exists()) {
                        throw new InvalidArgumentException('Track is incompatible with the selected subject.');
                    }
                }
                $classifiedKey = [...$key, 'subject_id' => $subject->id];
                $id = DB::table('textbooks')->where($classifiedKey)->value('id');
                if (! $id) {
                    $id = DB::table('textbooks')->where($key)->whereNull('subject_id')->value('id');
                    if ($id) {
                        DB::table('textbooks')->where('id', $id)->update(['subject_id' => $subject->id]);
                    } else {
                        $id = DB::table('textbooks')->insertGetId([
                            ...$classifiedKey,
                            'title' => $data['title'],
                            'source_url' => $data['source_url'],
                            'published' => $data['published'],
                        ]);
                    }
                }
                DB::table('textbooks')->where('id', $id)->update(['title' => $data['title'], 'source_url' => $data['source_url'], 'published' => $data['published']]);
                DB::table('textbook_tracks')->where('textbook_id', $id)->delete();
                foreach ($trackIds as $trackId) {
                    DB::table('textbook_tracks')->insert(['textbook_id' => $id, 'track_id' => $trackId]);
                }
            }

            return count($records);
        });
    }
}
