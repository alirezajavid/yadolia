<?php

declare(strict_types=1);

namespace App\Modules\Library\Http;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LibraryController
{
    public function structure(Request $request): JsonResponse
    {
        IdentityContext::from($request)->allow(Role::Admin, Role::Manager);

        return response()->json([
            'stages' => DB::table('education_stages')->orderBy('id')->get(),
            'branches' => DB::table('education_branches')->orderBy('id')->get(),
            'groups' => DB::table('education_groups')->orderBy('id')->get(),
            'tracks' => DB::table('education_tracks')->orderBy('id')->get(),
        ]);
    }

    public function schoolTracks(Request $request): JsonResponse
    {
        $actor = IdentityContext::from($request);
        $actor->allow(Role::Manager);

        return response()->json(DB::table('school_grade_tracks')->where('school_id', $actor->school())->get());
    }

    public function offerTrack(Request $request): JsonResponse
    {
        $actor = IdentityContext::from($request);
        $actor->allow(Role::Manager);
        $data = $request->validate(['grade_id' => 'required|integer|min:1', 'track_id' => 'required|integer|min:1']);
        $school = $actor->school();
        abort_unless(DB::table('school_grades')->where('school_id', $school)->where('grade_id', $data['grade_id'])->exists(), 422);
        abort_unless(DB::table('education_tracks as et')->join('education_groups as eg', 'eg.id', '=', 'et.group_id')->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')->join('grades as g', 'g.stage_id', '=', 'eb.stage_id')->where('g.id', $data['grade_id'])->where('et.id', $data['track_id'])->exists(), 422);
        DB::table('school_grade_tracks')->insertOrIgnore(['school_id' => $school, ...$data]);

        return response()->json(['message' => 'رشته در مدرسه فعال شد.']);
    }

    public function index(Request $request): JsonResponse
    {
        $actor = IdentityContext::from($request);
        $data = $request->validate(['grade_id' => 'nullable|integer|min:1', 'subject_id' => 'nullable|integer|min:1', 'track_id' => 'nullable|integer|min:1', 'edition' => 'nullable|string|max:30']);
        $q = DB::table('textbooks as b')
            ->leftJoin('textbook_subjects as bs', 'bs.textbook_id', '=', 'b.id')
            ->leftJoin('subjects as s', 's.id', '=', 'bs.subject_id')
            ->leftJoin('grades as g', 'g.id', '=', 's.grade_id')
            ->leftJoin('education_tracks as t', 't.id', '=', 'bs.track_id')
            ->leftJoin('education_groups as eg', 'eg.id', '=', 't.group_id')
            ->leftJoin('education_branches as eb', 'eb.id', '=', 'eg.branch_id')
            ->leftJoin('education_stages as es', 'es.id', '=', 'g.stage_id');
        if ($actor->role !== Role::Admin) {
            $q->whereNotNull('bs.subject_id')->where(fn (Builder $classified) => $classified->where('g.level', '<', 10)->orWhereNotNull('bs.track_id'));
            $q->where('b.published', true);
            $this->scope($q, $actor);
        }
        foreach (['grade_id' => 'g.id', 'subject_id' => 's.id', 'track_id' => 'bs.track_id', 'edition' => 'b.edition'] as $key => $column) {
            if (isset($data[$key])) {
                $q->where($column, $data[$key]);
            }
        }

        $columns = ['b.id', 'b.title', 'b.official_code', 'b.edition', 'b.source_url', 'b.published', 'g.id as grade_id', 'g.title as grade_title', 's.id as subject_id', 's.title as subject_title', 'bs.track_id', 't.title as track_title', 'eg.title as group_title', 'eb.title as branch_title', 'es.title as stage_title'];
        if ($actor->role === Role::Admin) {
            $columns[] = 'b.source_metadata';
        }

        return response()->json($q->select($columns)->distinct()->orderBy('g.id')->orderBy('b.title')->orderBy('b.id')->paginate(50));
    }

    public function removeGrade(Request $request, int $book, int $grade): JsonResponse
    {
        IdentityContext::from($request)->allow(Role::Admin);
        DB::transaction(function () use ($book, $grade): void {
            abort_unless(DB::table('textbooks')->where('id', $book)->lockForUpdate()->exists(), 404);
            $removed = DB::table('textbook_subjects')->where('textbook_id', $book)
                ->whereIn('subject_id', DB::table('subjects')->where('grade_id', $grade)->select('id'))->delete();
            abort_unless($removed > 0, 404);
        });

        return response()->json(['message' => 'کتاب از پایه حذف شد.']);
    }

    public function moveGrade(Request $request, int $book, int $grade): JsonResponse
    {
        IdentityContext::from($request)->allow(Role::Admin);
        $data = $request->validate(['grade_id' => 'required|integer|exists:grades,id']);
        abort_if((int) $data['grade_id'] === $grade, 422);
        DB::transaction(function () use ($book, $grade, $data): void {
            $record = DB::table('textbooks')->where('id', $book)->lockForUpdate()->first();
            abort_unless($record, 404);
            $target = DB::table('grades')->where('id', $data['grade_id'])->first();
            $removed = DB::table('textbook_subjects')->where('textbook_id', $book)
                ->whereIn('subject_id', DB::table('subjects')->where('grade_id', $grade)->select('id'))->delete();
            abort_unless($removed > 0, 404);
            if (! DB::table('textbook_subjects')->where('textbook_id', $book)->whereIn('subject_id', DB::table('subjects')->where('grade_id', $target->id)->select('id'))->exists()) {
                DB::table('subjects')->insertOrIgnore(['grade_id' => $target->id, 'title' => $record->title]);
                $subject = DB::table('subjects')->where('grade_id', $target->id)->where('title', $record->title)->value('id');
                DB::table('textbook_subjects')->insert(['textbook_id' => $book, 'subject_id' => $subject, 'track_id' => null]);
                if ($target->level >= 10) {
                    DB::table('textbooks')->where('id', $book)->update(['published' => false]);
                }
            }
        });

        return response()->json(['message' => 'پایه کتاب تغییر کرد.']);
    }

    private function scope(Builder $q, IdentityContext $actor): void
    {
        $school = $actor->school();
        if ($actor->role === Role::Manager) {
            $q->whereExists(function (Builder $allowed) use ($school): void {
                $allowed->selectRaw('1')->from('school_grades as sg')->where('sg.school_id', $school)->whereColumn('sg.grade_id', 'g.id')
                    ->where(function (Builder $tracks) use ($school): void {
                        $tracks->whereNull('bs.track_id')->orWhereExists(function (Builder $offered) use ($school): void {
                            $offered->selectRaw('1')->from('school_grade_tracks as sgt')->where('sgt.school_id', $school)->whereColumn('sgt.grade_id', 'g.id')->whereColumn('sgt.track_id', 'bs.track_id');
                        });
                    });
            });

            return;
        }
        $q->whereExists(function (Builder $allowed) use ($actor, $school): void {
            $allowed->selectRaw('1')->from('classrooms as c')->where('c.school_id', $school)->where('c.state', 'active')->whereColumn('c.grade_id', 'g.id')
                ->where(fn (Builder $track) => $track->whereNull('bs.track_id')->orWhereColumn('bs.track_id', 'c.track_id'));
            if ($actor->role === Role::Teacher) {
                $allowed->join('classroom_subjects as cs', 'cs.classroom_id', '=', 'c.id')->join('teacher_assignments as ta', 'ta.classroom_subject_id', '=', 'cs.id')
                    ->where('cs.school_id', $school)->where('ta.school_id', $school)->whereColumn('cs.subject_id', 's.id')
                    ->where('ta.teacher_membership_id', $actor->membershipId)->where('ta.starts_at', '<=', now())->whereNull('ta.ends_at');
            } else {
                $allowed->join('enrollments as e', 'e.classroom_id', '=', 'c.id')->join('student_profiles as p', 'p.id', '=', 'e.student_id')
                    ->where('e.school_id', $school)->where('p.school_id', $school)->where('p.active', true)->whereNull('e.left_at')->where('e.joined_at', '<=', now());
                if ($actor->role === Role::Student) {
                    $allowed->where('p.membership_id', $actor->membershipId);
                } else {
                    $allowed->join('parent_links as pl', 'pl.student_id', '=', 'p.id')->where('pl.school_id', $school)->where('pl.parent_membership_id', $actor->membershipId)->whereNull('pl.revoked_at');
                }
            }
        });
    }
}
