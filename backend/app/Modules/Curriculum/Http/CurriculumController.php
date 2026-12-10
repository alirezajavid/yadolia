<?php

declare(strict_types=1);

namespace App\Modules\Curriculum\Http;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CurriculumController
{
    public function grades(Request $r): JsonResponse
    {
        IdentityContext::from($r);

        return response()->json(DB::table('grades')->orderBy('level')->get());
    }

    public function subjects(Request $r): JsonResponse
    {
        IdentityContext::from($r);

        return response()->json(DB::table('subjects')->where('grade_id', $r->route('grade'))->orderBy('title')->get());
    }

    public function createSubject(Request $r): JsonResponse
    {
        IdentityContext::from($r)->allow(Role::Admin);
        $grade = $r->route('grade');
        abort_unless(DB::table('grades')->where('id', $grade)->exists(), 404);
        $data = $r->validate(['title' => 'required|string|max:100']);
        abort_if(DB::table('subjects')->where('grade_id', $grade)->where('title', $data['title'])->exists(), 409);
        $id = (string) Str::ulid();
        DB::table('subjects')->insert(['id' => $id, 'grade_id' => $grade, 'title' => $data['title']]);

        return response()->json(['id' => $id], 201);
    }
}
