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
        $data = $r->validate(['stable_code' => 'required|string|regex:/^[A-Za-z0-9_.-]+$/|max:120', 'title' => 'required|string|max:120', 'definition' => 'nullable|string|max:3000', 'expected_time_ms' => 'nullable|integer|min:100|max:3600000']);

        return response()->json(['id' => $this->catalog->createSkill($actor, $r->route('system'), $data)], 201);
    }

    public function nodes(Request $r): JsonResponse
    {
        return response()->json($this->catalog->nodes(IdentityContext::from($r), $r->route('version')));
    }

    public function createNode(Request $r): JsonResponse
    {
        $actor = $this->admin($r);
        $data = $r->validate(['kind' => 'required|in:grade,track,subject,chapter,topic,skill,subskill', 'title' => 'required|string|max:120', 'parent_id' => 'nullable|ulid', 'skill_version_id' => 'nullable|ulid', 'position' => 'nullable|integer|min:0|max:100000']);
        $data['position'] ??= 0;

        return response()->json(['id' => $this->catalog->node($actor, $r->route('version'), $data)], 201);
    }

    public function publish(Request $r): JsonResponse
    {
        $this->catalog->publish($this->admin($r), $r->route('version'));

        return response()->json(['message' => 'نسخه منتشر شد.']);
    }
}
