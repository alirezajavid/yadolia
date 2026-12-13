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
