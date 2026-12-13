<?php

declare(strict_types=1);

namespace App\Modules\Curriculum\Http;

use App\Modules\Curriculum\Application\CatalogService;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CatalogController
{
    public function __construct(private CatalogService $catalog) {}

    private function admin(Request $r): IdentityContext
    {
        $actor = IdentityContext::from($r);
        $actor->allow(Role::Admin);

        return $actor;
    }

    public function systems(Request $r): JsonResponse
    {
        IdentityContext::from($r);

        return response()->json(DB::table('education_systems')->orderBy('title')->paginate(50));
    }

    public function createSystem(Request $r): JsonResponse
    {
        $actor = $this->admin($r);
        $data = $r->validate(['code' => 'required|regex:/^[a-z0-9-]+$/|max:80|unique:education_systems,code', 'title' => 'required|string|max:120', 'locale' => 'required|regex:/^[a-z]{2}(-[A-Z]{2})?$/']);

        return response()->json(['id' => $this->catalog->createSystem($actor, $data)], 201);
    }

    public function versions(Request $r): JsonResponse
    {
        return response()->json($this->catalog->versions(IdentityContext::from($r), $r->route('system')));
    }

    public function createVersion(Request $r): JsonResponse
    {
        $actor = $this->admin($r);
        $data = $r->validate(['title' => 'required|string|max:120']);

        return response()->json(['id' => $this->catalog->createVersion($actor, $r->route('system'), $data['title'])], 201);
    }

    public function createSkill(Request $r): JsonResponse
    {
        $actor = $this->admin($r);
        $data = $r->validate(['stable_code' => 'required|string|regex:/^[A-Za-z0-9_.-]+$/|max:120', 'subject_id' => 'required|integer|exists:subjects,id', 'title' => 'required|string|max:120', 'definition' => 'nullable|string|max:3000', 'expected_time_ms' => 'nullable|integer|min:100|max:3600000']);

        return response()->json(['id' => $this->catalog->createSkill($actor, $r->route('system'), $data)], 201);
    }

    public function skills(Request $r): JsonResponse
    {
        $this->admin($r);
        $data = $r->validate([
            'system_id' => 'nullable|integer|exists:education_systems,id',
            'grade_id' => 'nullable|integer|exists:grades,id',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'search' => 'nullable|string|max:120',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return response()->json($this->catalog->skills(IdentityContext::from($r), $data));
    }

    public function updateSkill(Request $r): JsonResponse
    {
        $actor = $this->admin($r);
        $data = $r->validate([
            'stable_code' => 'sometimes|required|string|regex:/^[A-Za-z0-9_.-]+$/|max:120',
            'title' => 'sometimes|required|string|max:120',
            'definition' => 'nullable|string|max:3000',
            'expected_time_ms' => 'nullable|integer|min:100|max:3600000',
        ]);
        $version = $this->catalog->updateSkill($actor, $r->route('skill'), $data);

        return response()->json(['skill_version_id' => $version, 'message' => 'مهارت ذخیره شد.']);
    }

    public function deleteSkill(Request $r): JsonResponse
    {
        $this->catalog->deleteSkill($this->admin($r), $r->route('skill'));

        return response()->json(['message' => 'مهارت حذف شد.']);
    }

    public function nodes(Request $r): JsonResponse
    {
        return response()->json($this->catalog->nodes(IdentityContext::from($r), $r->route('version')));
    }

    public function createNode(Request $r): JsonResponse
    {
        $actor = $this->admin($r);
        $data = $r->validate(['kind' => 'required|in:grade,track,subject,chapter,topic,skill,subskill', 'title' => 'required|string|max:120', 'parent_id' => 'nullable|string|regex:/^[1-9][0-9]{0,18}$/', 'skill_version_id' => 'nullable|string|regex:/^[1-9][0-9]{0,18}$/', 'position' => 'nullable|integer|min:0|max:100000']);
        $data['position'] ??= 0;

        return response()->json(['id' => $this->catalog->node($actor, $r->route('version'), $data)], 201);
    }

    public function publish(Request $r): JsonResponse
    {
        $this->catalog->publish($this->admin($r), $r->route('version'));

        return response()->json(['message' => 'نسخه منتشر شد.']);
    }

    public function updateSystem(Request $r): JsonResponse
    {
        $this->admin($r);
        $data = $r->validate(['title' => 'required|string|max:120', 'locale' => 'required|regex:/^[a-z]{2}(-[A-Z]{2})?$/']);
        $q = DB::table('education_systems')->where('id', $r->route('system'));
        abort_unless($q->exists(), 404);
        $q->update($data);

        return response()->json(['message' => 'نظام آموزشی ذخیره شد.']);
    }

    public function deleteSystem(Request $r): JsonResponse
    {
        $this->admin($r);
        $id = $r->route('system');
        DB::transaction(function () use ($id): void {
            $q = DB::table('education_systems')->where('id', $id);
            abort_unless($q->lockForUpdate()->first(), 404);
            abort_if(DB::table('curriculum_versions')->where('system_id', $id)->exists() || DB::table('skills')->where('system_id', $id)->exists(), 409, 'نظام آموزشی دارای سابقه است.');
            $q->delete();
        });

        return response()->json(['message' => 'نظام آموزشی حذف شد.']);
    }

    public function updateVersion(Request $r): JsonResponse
    {
        $this->admin($r);
        $data = $r->validate(['title' => 'required|string|max:120']);
        DB::transaction(function () use ($r, $data): void {
            $q = DB::table('curriculum_versions')->where('id', $r->route('version'))->where('system_id', $r->route('system'));
            $row = $q->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->published_at, 409);
            $q->update($data);
        });

        return response()->json(['message' => 'نسخه ذخیره شد.']);
    }

    public function deleteVersion(Request $r): JsonResponse
    {
        $this->admin($r);
        DB::transaction(function () use ($r): void {
            $q = DB::table('curriculum_versions')->where('id', $r->route('version'))->where('system_id', $r->route('system'));
            $row = $q->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->published_at || DB::table('curriculum_nodes')->where('version_id', $row->id)->exists(), 409, 'فقط پیش‌نویس خالی را می‌توان حذف کرد.');
            $q->delete();
        });

        return response()->json(['message' => 'نسخه حذف شد.']);
    }

    public function updateNode(Request $r): JsonResponse
    {
        $this->admin($r);
        $data = $r->validate(['title' => 'required|string|max:120']);
        DB::transaction(function () use ($r, $data): void {
            $v = DB::table('curriculum_versions')->where('id', $r->route('version'))->lockForUpdate()->first();
            abort_unless($v, 404);
            abort_if($v->published_at, 409);
            $q = DB::table('curriculum_nodes')->where('version_id', $v->id)->where('id', $r->route('node'));
            abort_unless($q->exists(), 404);
            $q->update($data);
        });

        return response()->json(['message' => 'گره ذخیره شد.']);
    }

    public function deleteNode(Request $r): JsonResponse
    {
        $this->admin($r);
        DB::transaction(function () use ($r): void {
            $v = DB::table('curriculum_versions')->where('id', $r->route('version'))->lockForUpdate()->first();
            abort_unless($v, 404);
            abort_if($v->published_at, 409);
            $q = DB::table('curriculum_nodes')->where('version_id', $v->id)->where('id', $r->route('node'));
            abort_unless($q->exists(), 404);
            abort_if(DB::table('curriculum_nodes')->where('version_id', $v->id)->where('parent_id', $r->route('node'))->exists(), 409, 'ابتدا زیرمجموعه‌ها حذف شوند.');
            $q->delete();
        });

        return response()->json(['message' => 'گره حذف شد.']);
    }
}
