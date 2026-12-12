<?php

declare(strict_types=1);

namespace App\Modules\Library\Http;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class LibraryController
{
    public function structure(Request $request): JsonResponse
    {
        IdentityContext::from($request)->allow(Role::Admin, Role::Manager);

        return response()->json([
            'stages' => DB::table('education_stages')->orderBy('id')->get(),
            'branches' => DB::table('education_branches')->orderBy('id')->get(),
            'groups' => DB::table('education_groups')->orderBy('id')->get(),
            'tracks' => DB::table('education_tracks as et')
                ->join('education_groups as eg', 'eg.id', '=', 'et.group_id')
                ->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')
                ->select('et.id', 'et.group_id', 'et.code', 'et.title', 'eb.stage_id', 'eb.title as branch_title', 'eg.title as group_title')
                ->orderBy('et.id')->get(),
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
        $data = $request->validate([
            'grade_id' => 'nullable|integer|min:1',
            'subject_id' => 'nullable|integer|min:1',
            'track_id' => 'nullable|integer|min:1',
            'edition' => 'nullable|string|max:30',
            'search' => 'nullable|string|max:200',
            'published' => 'nullable|boolean',
        ]);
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
        if (isset($data['published'])) {
            $q->where('b.published', $data['published']);
        }
        if (! empty($data['search'])) {
            $search = trim($data['search']);
            $q->where(function (Builder $searchQuery) use ($search): void {
                $searchQuery->where('b.title', 'like', "%{$search}%")
                    ->orWhere('b.official_code', 'like', "%{$search}%")
                    ->orWhere('b.edition', 'like', "%{$search}%")
                    ->orWhere('s.title', 'like', "%{$search}%")
                    ->orWhere('t.title', 'like', "%{$search}%");
            });
        }

        $columns = ['b.id', 'b.title', 'b.official_code', 'b.edition', 'b.source_url', 'b.storage_path', 'b.published', 'g.id as grade_id', 'g.title as grade_title', 's.id as subject_id', 's.title as subject_title', 'bs.track_id', 't.title as track_title', 'eg.title as group_title', 'eb.title as branch_title', 'es.title as stage_title'];
        if ($actor->role === Role::Admin) {
            $columns[] = 'b.source_metadata';
        }

        $page = $q->select($columns)->distinct()->orderBy('g.id')->orderBy('b.title')->orderBy('b.id')->paginate(50);
        $page->getCollection()->transform(fn (object $book): object => (object) [...(array) $book, 'study_url' => $this->studyUrl($request, $book)]);

        return response()->json($page);
    }

    public function show(Request $request, int $book): JsonResponse
    {
        $this->admin($request);

        return response()->json($this->details($request, $book));
    }

    public function create(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $this->bookData($request);
        $placements = $this->normalizePlacements($data['placements']);
        $id = $this->writeBook($data, $placements);

        return response()->json($this->details($request, $id), 201);
    }

    public function update(Request $request, int $book): JsonResponse
    {
        $this->admin($request);
        $data = $this->bookData($request);
        $placements = $this->normalizePlacements($data['placements']);
        $this->writeBook($data, $placements, $book);

        return response()->json($this->details($request, $book));
    }

    public function destroy(Request $request, int $book): JsonResponse
    {
        $this->admin($request);
        DB::transaction(function () use ($book): void {
            $record = DB::table('textbooks')->where('id', $book)->lockForUpdate()->first();
            abort_unless($record, 404);
            DB::table('textbooks')->where('id', $book)->delete();
        });

        return response()->json(['message' => 'کتاب حذف شد.']);
    }

    public function read(Request $request, int $book): Response
    {
        $actor = IdentityContext::from($request);
        $record = $this->accessibleBook($actor, $book);
        $path = $this->localPdfPath($record->storage_path);
        if ($path !== null) {
            $filename = basename($path);

            return response()->file($path, [
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'Content-Type' => 'application/pdf',
            ]);
        }

        return redirect()->away($record->source_url);
    }

    private function admin(Request $request): IdentityContext
    {
        $actor = IdentityContext::from($request);
        $actor->allow(Role::Admin);

        return $actor;
    }

    private function bookData(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:200',
            'official_code' => 'required|string|max:80',
            'edition' => ['required', 'string', 'max:30', 'regex:/^[0-9]{4}-[0-9]{4}$/D'],
            'source_url' => 'required|url:http,https|max:2048',
            'storage_path' => ['nullable', 'string', 'max:255', 'regex:/^docs\\/book\\/[A-Za-z0-9._\\/-]+\\.pdf$/D'],
            'published' => 'sometimes|boolean',
            'placements' => 'required|array|min:1',
            'placements.*.subject_id' => 'required|integer|exists:subjects,id',
            'placements.*.track_id' => 'nullable|integer|exists:education_tracks,id',
        ]);
    }

    private function normalizePlacements(array $placements): array
    {
        $normalized = [];
        $seen = [];
        foreach ($placements as $placement) {
            $subject = DB::table('subjects as s')
                ->join('grades as g', 'g.id', '=', 's.grade_id')
                ->where('s.id', $placement['subject_id'])
                ->select('s.id', 's.grade_id', 'g.level', 'g.stage_id')
                ->first();
            abort_unless($subject, 422, 'درس انتخاب‌شده معتبر نیست.');

            $trackId = isset($placement['track_id']) && $placement['track_id'] !== '' ? (int) $placement['track_id'] : null;
            if ($subject->level >= 10 && $trackId === null) {
                abort(422, 'برای کتاب‌های متوسطه دوم، تعیین رشته الزامی است.');
            }
            if ($subject->level < 10 && $trackId !== null) {
                abort(422, 'برای پایه‌های قبل از متوسطه دوم، رشته نباید تعیین شود.');
            }
            if ($trackId !== null) {
                $track = DB::table('education_tracks as et')
                    ->join('education_groups as eg', 'eg.id', '=', 'et.group_id')
                    ->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')
                    ->where('et.id', $trackId)
                    ->select('et.id', 'eb.stage_id')
                    ->first();
                abort_unless($track && (int) $track->stage_id === (int) $subject->stage_id, 422, 'رشته با پایه انتخاب‌شده سازگار نیست.');
                abort_unless(DB::table('grade_track_subjects')->where('track_id', $trackId)->where('subject_id', $subject->id)->exists(), 422, 'این درس در رشته انتخاب‌شده تعریف نشده است.');
            }

            $key = $subject->id.':'.($trackId ?? 'none');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $normalized[] = ['subject_id' => (int) $subject->id, 'track_id' => $trackId];
        }

        abort_if($normalized === [], 422, 'حداقل یک تخصیص درسی لازم است.');

        return $normalized;
    }

    private function writeBook(array $data, array $placements, ?int $id = null): int
    {
        return (int) DB::transaction(function () use ($data, $placements, $id): int {
            $system = DB::table('education_systems')->where('code', 'ir')->value('id');
            abort_unless($system, 422, 'نظام آموزشی ایران یافت نشد.');
            $fields = [
                'system_id' => $system,
                'official_code' => trim($data['official_code']),
                'edition' => trim($data['edition']),
                'title' => trim($data['title']),
                'source_url' => trim($data['source_url']),
                'storage_path' => ($data['storage_path'] ?? null) ?: null,
                'published' => (bool) ($data['published'] ?? false),
            ];
            if ($id === null) {
                $id = (int) DB::table('textbooks')->insertGetId($fields);
            } else {
                abort_unless(DB::table('textbooks')->where('id', $id)->lockForUpdate()->exists(), 404);
                unset($fields['system_id']);
                DB::table('textbooks')->where('id', $id)->update($fields);
            }

            DB::table('textbook_subjects')->where('textbook_id', $id)->delete();
            foreach ($placements as $placement) {
                DB::table('textbook_subjects')->insert([
                    'textbook_id' => $id,
                    'subject_id' => $placement['subject_id'],
                    'track_id' => $placement['track_id'],
                ]);
            }

            return $id;
        });
    }

    private function details(Request $request, int $book): array
    {
        $record = DB::table('textbooks')->where('id', $book)->first();
        abort_unless($record, 404);
        $placements = DB::table('textbook_subjects as bs')
            ->join('subjects as s', 's.id', '=', 'bs.subject_id')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->leftJoin('education_tracks as t', 't.id', '=', 'bs.track_id')
            ->where('bs.textbook_id', $book)
            ->select('s.id as subject_id', 's.title as subject_title', 'g.id as grade_id', 'g.title as grade_title', 'g.level', 'g.stage_id', 'bs.track_id', 't.title as track_title')
            ->orderBy('g.level')->orderBy('s.title')->orderBy('t.title')->get()->map(fn (object $placement): array => (array) $placement)->all();

        return [...(array) $record, 'study_url' => $this->studyUrl($request, $record), 'placements' => $placements];
    }

    private function studyUrl(Request $request, object $book): string
    {
        if (! empty($book->storage_path)) {
            return url('/api/v1/'.(string) $request->route('role').'/library/'.$book->id.'/read');
        }

        return (string) $book->source_url;
    }

    private function accessibleBook(IdentityContext $actor, int $book): object
    {
        $q = DB::table('textbooks as b')
            ->leftJoin('textbook_subjects as bs', 'bs.textbook_id', '=', 'b.id')
            ->leftJoin('subjects as s', 's.id', '=', 'bs.subject_id')
            ->leftJoin('grades as g', 'g.id', '=', 's.grade_id')
            ->where('b.id', $book);
        if ($actor->role !== Role::Admin) {
            $q->whereNotNull('bs.subject_id')->where(fn (Builder $classified) => $classified->where('g.level', '<', 10)->orWhereNotNull('bs.track_id'));
            $q->where('b.published', true);
            $this->scope($q, $actor);
        }
        $record = $q->select('b.*')->first();
        abort_unless($record, 404);

        return $record;
    }

    private function localPdfPath(?string $storagePath): ?string
    {
        if (! $storagePath) {
            return null;
        }
        $root = dirname(base_path());
        $allowed = realpath($root.'/docs/book');
        $candidate = realpath($root.'/'.ltrim($storagePath, '/'));
        if (! $allowed || ! $candidate || ! is_file($candidate) || ! str_starts_with($candidate, $allowed.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidate;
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
