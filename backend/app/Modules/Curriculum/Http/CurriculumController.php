<?php

declare(strict_types=1);

namespace App\Modules\Curriculum\Http;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CurriculumController
{
    public function grades(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $grades = DB::table('grades');
        if ($actor->schoolId !== null) {
            $offered = DB::table('school_grades')->where('school_id', $actor->schoolId);
            if ((clone $offered)->exists()) {
                $grades->whereIn('id', $offered->select('grade_id'));
            }
        }

        return response()->json($grades->orderBy('level')->get());
    }

    public function subjects(Request $r): JsonResponse
    {
        IdentityContext::from($r);

        $data = $r->validate(['track_id' => 'nullable|integer|min:1']);
        $subjects = DB::table('subjects')->where('grade_id', $r->route('grade'));
        if (isset($data['track_id'])) {
            $subjects->whereIn('id', DB::table('grade_track_subjects')->where('track_id', $data['track_id'])->select('subject_id'));
        }

        return response()->json($subjects->orderBy('title')->get());
    }

    public function createSubject(Request $r): JsonResponse
    {
        IdentityContext::from($r)->allow(Role::Admin);
        $grade = $r->route('grade');
        abort_unless(DB::table('grades')->where('id', $grade)->exists(), 404);
        $data = $r->validate(['title' => 'required|string|max:100']);
        abort_if(DB::table('subjects')->where('grade_id', $grade)->where('title', $data['title'])->exists(), 409);
        $id = (string) DB::table('subjects')->insertGetId(['grade_id' => $grade, 'title' => $data['title']]);

        return response()->json(['id' => $id], 201);
    }

    public function updateSubject(Request $r): JsonResponse
    {
        IdentityContext::from($r)->allow(Role::Admin);
        $data = $r->validate(['title' => 'required|string|max:100']);
        $q = DB::table('subjects')->where('grade_id', $r->route('grade'))->where('id', $r->route('subject'));
        abort_unless($q->exists(), 404);
        abort_if(DB::table('subjects')->where('grade_id', $r->route('grade'))->where('title', $data['title'])->where('id', '!=', $r->route('subject'))->exists(), 409);
        $q->update($data);

        return response()->json(['message' => 'درس ذخیره شد.']);
    }

    public function deleteSubject(Request $r): JsonResponse
    {
        IdentityContext::from($r)->allow(Role::Admin);
        $id = $r->route('subject');
        DB::transaction(function () use ($r, $id): void {
            $q = DB::table('subjects')->where('grade_id', $r->route('grade'))->where('id', $id);
            abort_unless($q->lockForUpdate()->first(), 404);
            abort_if(DB::table('classroom_subjects')->where('subject_id', $id)->exists() || DB::table('game_versions')->where('subject_id', $id)->exists(), 409, 'درس در حال استفاده است.');
            abort_if(DB::table('grade_track_subjects')->where('subject_id', $id)->exists() || DB::table('textbook_subjects')->where('subject_id', $id)->exists(), 409, 'درس در برنامه رشته یا کتابخانه استفاده شده است.');
            $q->delete();
        });

        return response()->json(['message' => 'درس حذف شد.']);
    }
}
