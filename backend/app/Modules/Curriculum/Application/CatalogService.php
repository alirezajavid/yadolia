<?php

declare(strict_types=1);

namespace App\Modules\Curriculum\Application;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Support\Facades\DB;

final class CatalogService
{
    private const PARENTS = ['grade' => [null], 'track' => ['grade'], 'subject' => ['grade', 'track'], 'chapter' => ['subject'], 'topic' => ['chapter'], 'skill' => ['topic'], 'subskill' => ['skill']];

    public function createSystem(IdentityContext $actor, array $data): string
    {
        $actor->allow(Role::Admin);
        $id = (string) DB::table('education_systems')->insertGetId([...$data]);

        return $id;
    }

    public function createVersion(IdentityContext $actor, string $system, string $title): string
    {
        $actor->allow(Role::Admin);

        return DB::transaction(function () use ($system, $title) {
            abort_unless(DB::table('education_systems')->where('id', $system)->lockForUpdate()->first(), 404);
            $version = (int) DB::table('curriculum_versions')->where('system_id', $system)->max('version') + 1;
            $id = (string) DB::table('curriculum_versions')->insertGetId(['system_id' => $system, 'version' => $version, 'title' => $title]);

            return $id;
        });
    }

    public function createSkill(IdentityContext $actor, string $system, array $data): string
    {
        $actor->allow(Role::Admin);

        return DB::transaction(function () use ($system, $data) {
            abort_unless(DB::table('education_systems')->where('id', $system)->lockForUpdate()->first(), 404);
            abort_unless(DB::table('subjects')->where('id', $data['subject_id'])->exists(), 422);
            $skill = DB::table('skills')->where('system_id', $system)->where('subject_id', $data['subject_id'])->where('stable_code', $data['stable_code'])->first();
            $skillId = $skill?->id;
            if (! $skill) {
                $skillId = (string) DB::table('skills')->insertGetId(['system_id' => $system, 'subject_id' => $data['subject_id'], 'stable_code' => $data['stable_code']]);
            }
            unset($data['stable_code'], $data['subject_id']);
            $id = (string) DB::table('skill_versions')->insertGetId(['skill_id' => $skillId, 'version' => (int) DB::table('skill_versions')->where('skill_id', $skillId)->max('version') + 1, ...$data]);

            return $id;
        });
    }

    public function skills(IdentityContext $actor, array $filters)
    {
        $actor->allow(Role::Admin);
        $latest = DB::table('skill_versions')
            ->select('skill_id', DB::raw('MAX(version) AS version'))
            ->groupBy('skill_id');
        $query = DB::table('skills as s')
            ->join('education_systems as es', 'es.id', '=', 's.system_id')
            ->join('subjects as sub', 'sub.id', '=', 's.subject_id')
            ->join('grades as g', 'g.id', '=', 'sub.grade_id')
            ->joinSub($latest, 'latest', function ($join): void {
                $join->on('latest.skill_id', '=', 's.id');
            })
            ->join('skill_versions as sv', function ($join): void {
                $join->on('sv.skill_id', '=', 's.id')->on('sv.version', '=', 'latest.version');
            })
            ->select([
                's.id', 's.system_id', 'es.code as system_code', 'es.title as system_title',
                's.subject_id', 'sub.title as subject_title', 'sub.grade_id', 'g.level as grade_level',
                'g.title as grade_title', 's.stable_code', 'sv.id as skill_version_id',
                'sv.version', 'sv.title', 'sv.definition', 'sv.expected_time_ms',
            ])
            ->orderBy('g.level')->orderBy('sub.title')->orderBy('s.stable_code');

        if (isset($filters['system_id'])) {
            $query->where('s.system_id', $filters['system_id']);
        }
        if (isset($filters['grade_id'])) {
            $query->where('sub.grade_id', $filters['grade_id']);
        }
        if (isset($filters['subject_id'])) {
            $query->where('s.subject_id', $filters['subject_id']);
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($search): void {
                $q->where('s.stable_code', 'like', $search)->orWhere('sv.title', 'like', $search)->orWhere('sv.definition', 'like', $search);
            });
        }

        return $query->paginate((int) ($filters['per_page'] ?? 50));
    }

    public function updateSkill(IdentityContext $actor, string $skill, array $data): string
    {
        $actor->allow(Role::Admin);

        return DB::transaction(function () use ($skill, $data): string {
            $row = DB::table('skills')->where('id', $skill)->lockForUpdate()->first();
            abort_unless($row, 404);
            $latest = DB::table('skill_versions')->where('skill_id', $skill)->orderByDesc('version')->lockForUpdate()->first();
            abort_unless($latest, 409, 'نسخه‌ای برای این مهارت ثبت نشده است.');

            if (isset($data['stable_code']) && $data['stable_code'] !== $row->stable_code) {
                abort_if(DB::table('skills')->where('system_id', $row->system_id)->where('subject_id', $row->subject_id)->where('stable_code', $data['stable_code'])->where('id', '!=', $skill)->exists(), 409, 'شناسه پایدار مهارت تکراری است.');
                DB::table('skills')->where('id', $skill)->update(['stable_code' => $data['stable_code']]);
            }

            unset($data['stable_code']);
            $data = array_filter($data, static fn ($value, $key): bool => $value !== null || $key === 'definition', ARRAY_FILTER_USE_BOTH);
            $published = DB::table('curriculum_nodes as cn')
                ->join('curriculum_versions as cv', 'cv.id', '=', 'cn.version_id')
                ->where('cn.skill_version_id', $latest->id)
                ->whereNotNull('cv.published_at')
                ->exists();
            if ($published) {
                $newVersion = (int) $latest->version + 1;

                return (string) DB::table('skill_versions')->insertGetId([
                    'skill_id' => $skill,
                    'version' => $newVersion,
                    'title' => $data['title'] ?? $latest->title,
                    'definition' => array_key_exists('definition', $data) ? $data['definition'] : $latest->definition,
                    'expected_time_ms' => array_key_exists('expected_time_ms', $data) ? $data['expected_time_ms'] : $latest->expected_time_ms,
                ]);
            }

            DB::table('skill_versions')->where('id', $latest->id)->update($data);

            return (string) $latest->id;
        });
    }

    public function deleteSkill(IdentityContext $actor, string $skill): void
    {
        $actor->allow(Role::Admin);

        DB::transaction(function () use ($skill): void {
            $row = DB::table('skills')->where('id', $skill)->lockForUpdate()->first();
            abort_unless($row, 404);
            $versions = DB::table('skill_versions')->where('skill_id', $skill)->pluck('id');
            abort_if($versions->isEmpty(), 409, 'نسخه‌ای برای این مهارت ثبت نشده است.');
            $used = DB::table('curriculum_nodes')->whereIn('skill_version_id', $versions)->exists()
                || DB::table('question_version_skills')->whereIn('skill_version_id', $versions)->exists()
                || DB::table('skill_evidence')->whereIn('skill_version_id', $versions)->exists()
                || DB::table('skill_review_schedules')->whereIn('skill_version_id', $versions)->exists();
            abort_if($used, 409, 'این مهارت در برنامه درسی، بانک سؤال یا سوابق یادگیری استفاده شده و قابل حذف نیست.');
            DB::table('skill_versions')->where('skill_id', $skill)->delete();
            DB::table('skills')->where('id', $skill)->delete();
        });
    }

    public function node(IdentityContext $actor, string $version, array $data): string
    {
        $actor->allow(Role::Admin);

        return DB::transaction(function () use ($version, $data) {
            $v = DB::table('curriculum_versions')->where('id', $version)->lockForUpdate()->first();
            abort_unless($v, 404);
            abort_if($v->published_at, 409);
            $parent = isset($data['parent_id']) ? DB::table('curriculum_nodes')->where('version_id', $version)->where('id', $data['parent_id'])->first() : null;
            abort_if(isset($data['parent_id']) && ! $parent, 422);
            abort_unless(in_array($parent?->kind, self::PARENTS[$data['kind']], true), 422, 'نوع والد معتبر نیست.');
            if (in_array($data['kind'], ['skill', 'subskill'], true)) {
                abort_unless(isset($data['skill_version_id']) && DB::table('skill_versions as sv')->join('skills as s', 's.id', '=', 'sv.skill_id')->where('sv.id', $data['skill_version_id'])->where('s.system_id', $v->system_id)->exists(), 422);
            } else {
                abort_if(isset($data['skill_version_id']), 422);
            }
            $id = (string) DB::table('curriculum_nodes')->insertGetId(['version_id' => $version, ...$data]);

            return $id;
        });
    }

    public function publish(IdentityContext $actor, string $version): void
    {
        $actor->allow(Role::Admin);
        DB::transaction(function () use ($version) {
            $v = DB::table('curriculum_versions')->where('id', $version)->lockForUpdate()->first();
            abort_unless($v, 404);
            abort_if($v->published_at, 409);
            abort_unless(DB::table('curriculum_nodes')->where('version_id', $version)->whereIn('kind', ['skill', 'subskill'])->exists(), 422);
            DB::table('curriculum_versions')->where('id', $version)->update(['published_at' => now()]);
        });
    }

    public function versions(IdentityContext $actor, string $system)
    {
        $q = DB::table('curriculum_versions')->where('system_id', $system);
        if ($actor->role !== Role::Admin) {
            $q->whereNotNull('published_at');
        }

        return $q->orderByDesc('version')->paginate(50);
    }

    public function nodes(IdentityContext $actor, string $version)
    {
        $q = DB::table('curriculum_versions')->where('id', $version);
        if ($actor->role !== Role::Admin) {
            $q->whereNotNull('published_at');
        }
        abort_unless($q->exists(), 404);

        return DB::table('curriculum_nodes')->where('version_id', $version)->orderBy('position')->orderBy('id')->paginate(100);
    }

    public function publishedSkill(string $id): bool
    {
        return DB::table('curriculum_nodes as cn')->join('curriculum_versions as cv', 'cv.id', '=', 'cn.version_id')->where('cn.skill_version_id', $id)->whereNotNull('cv.published_at')->exists();
    }
}
