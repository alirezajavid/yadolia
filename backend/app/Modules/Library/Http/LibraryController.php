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
            ->leftJoin('subjects as s', 's.id', '=', 'b.subject_id')
            ->leftJoin('grades as g', 'g.id', '=', 's.grade_id')
            ->leftJoin('textbook_tracks as bt', 'bt.textbook_id', '=', 'b.id')
            ->leftJoin('education_tracks as t', 't.id', '=', 'bt.track_id')
            ->leftJoin('education_groups as eg', 'eg.id', '=', 't.group_id')
            ->leftJoin('education_branches as eb', 'eb.id', '=', 'eg.branch_id')
            ->leftJoin('education_stages as es', 'es.id', '=', 'g.stage_id');
        if ($actor->role !== Role::Admin) {
            $q->whereNotNull('b.subject_id')->where(fn (Builder $classified) => $classified->where('g.level', '<', 10)->orWhereNotNull('bt.track_id'));
            $q->where('b.published', true);
            $this->scope($q, $actor);
        }
        foreach (['grade_id' => 'g.id', 'subject_id' => 's.id', 'track_id' => 'bt.track_id', 'edition' => 'b.edition'] as $key => $column) {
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

        $columns = ['b.id', 'b.title', 'b.official_code', 'b.edition', 'b.source_url', 'b.storage_path', 'b.published', 'g.id as grade_id', 'g.title as grade_title', 's.id as subject_id', 's.title as subject_title', 'bt.track_id', 't.title as track_title', 'eg.title as group_title', 'eb.title as branch_title', 'es.title as stage_title'];
        if ($actor->role === Role::Admin) {
            $columns[] = 'b.source_metadata';
        }

        $page = $q->select($columns)->distinct()->orderBy('g.id')->orderBy('b.title')->orderBy('b.id')->paginate(50);
        $page->getCollection()->transform(fn (object $book): object => (object) [...(array) $book, 'study_url' => $this->studyUrl($request, $book)]);

        return response()->json($page);
    }

    public function show(Request $request, int|string $book): JsonResponse
    {
        $this->admin($request);
        $bookId = (int) $book;

        return response()->json($this->details($request, $bookId));
    }

    public function create(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $this->bookData($request);
        $placements = $this->normalizePlacements($data['placements']);
        $id = $this->writeBook($data, $placements);

        return response()->json($this->details($request, $id), 201);
    }

    public function update(Request $request, int|string $book): JsonResponse
    {
        $this->admin($request);
        $bookId = (int) $book;
        $data = $this->bookData($request);
        $placements = $this->normalizePlacements($data['placements']);
        $this->writeBook($data, $placements, $bookId);

        return response()->json($this->details($request, $bookId));
    }

    public function destroy(Request $request, int|string $book): JsonResponse
    {
        $this->admin($request);
        $bookId = (int) $book;
        DB::transaction(function () use ($bookId): void {
            $record = DB::table('textbooks')->where('id', $bookId)->lockForUpdate()->first();
            abort_unless($record, 404);
            DB::table('textbooks')->where('id', $bookId)->delete();
        });

        return response()->json(['message' => 'کتاب حذف شد.']);
    }

    public function read(Request $request, int|string $book): Response
    {
        $actor = IdentityContext::from($request);
        // Laravel route parameters arrive as strings even when constrained by whereNumber().
        $record = $this->accessibleBook($actor, (int) $book);

        return $this->streamBook($record);
    }

    public function publicRead(int|string $book): Response
    {
        $record = DB::table('textbooks')->where('id', (int) $book)->first();
        abort_unless($record, 404);

        return $this->streamBook($record);
    }

    private function streamBook(object $record): Response
    {
        $path = $this->localPdfPath($record->storage_path);
        if ($path !== null) {
            $filename = basename($path);

            return response()->file($path, [
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Accept-Ranges' => 'bytes',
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
            'placements' => 'required|array|size:1',
            'placements.0.subject_id' => 'required|integer|exists:subjects,id',
            'placements.0.track_ids' => 'nullable|array',
            'placements.0.track_ids.*' => 'integer|exists:education_tracks,id',
            'placements.0.track_id' => 'nullable|integer|exists:education_tracks,id',
        ]);
    }

    private function normalizePlacements(array $placements): array
    {
        abort_if(count($placements) !== 1, 422, 'هر کتاب فقط باید به یک درس از یک پایه متصل باشد.');
        $placement = $placements[0];
        $subject = DB::table('subjects as s')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->where('s.id', $placement['subject_id'])
            ->select('s.id', 's.grade_id', 'g.level', 'g.stage_id')
            ->first();
        abort_unless($subject, 422, 'درس انتخاب‌شده معتبر نیست.');

        $trackIds = array_values(array_unique(array_map('intval', $placement['track_ids'] ?? [])));
        if (isset($placement['track_id']) && $placement['track_id'] !== null && $placement['track_id'] !== '') {
            $trackIds[] = (int) $placement['track_id'];
            $trackIds = array_values(array_unique($trackIds));
        }
        if ($subject->level >= 10 && $trackIds === []) {
            abort(422, 'برای کتاب‌های متوسطه دوم، تعیین رشته الزامی است.');
        }
        if ($subject->level < 10 && $trackIds !== []) {
            abort(422, 'برای پایه‌های قبل از متوسطه دوم، رشته نباید تعیین شود.');
        }
        foreach ($trackIds as $trackId) {
            $track = DB::table('education_tracks as et')
                ->join('education_groups as eg', 'eg.id', '=', 'et.group_id')
                ->join('education_branches as eb', 'eb.id', '=', 'eg.branch_id')
                ->where('et.id', $trackId)
                ->select('et.id', 'eb.stage_id')
                ->first();
            abort_unless($track && (int) $track->stage_id === (int) $subject->stage_id, 422, 'رشته با پایه انتخاب‌شده سازگار نیست.');
            abort_unless(DB::table('grade_track_subjects')->where('track_id', $trackId)->where('subject_id', $subject->id)->exists(), 422, 'این درس در رشته انتخاب‌شده تعریف نشده است.');
        }

        return [['subject_id' => (int) $subject->id, 'track_ids' => $trackIds]];
    }

    private function writeBook(array $data, array $placements, ?int $id = null): int
    {
        return (int) DB::transaction(function () use ($data, $placements, $id): int {
            $system = DB::table('education_systems')->where('code', 'ir')->value('id');
            abort_unless($system, 422, 'نظام آموزشی ایران یافت نشد.');
            $fields = [
                'system_id' => $system,
                'subject_id' => $placements[0]['subject_id'],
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

            DB::table('textbook_tracks')->where('textbook_id', $id)->delete();
            foreach ($placements[0]['track_ids'] as $trackId) {
                DB::table('textbook_tracks')->insert(['textbook_id' => $id, 'track_id' => $trackId]);
            }

            return $id;
        });
    }

    private function details(Request $request, int $book): array
    {
        $record = DB::table('textbooks')->where('id', $book)->first();
        abort_unless($record, 404);
        $placements = DB::table('textbooks as b')
            ->join('subjects as s', 's.id', '=', 'b.subject_id')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->leftJoin('textbook_tracks as bt', 'bt.textbook_id', '=', 'b.id')
            ->leftJoin('education_tracks as t', 't.id', '=', 'bt.track_id')
            ->where('b.id', $book)
            ->select('s.id as subject_id', 's.title as subject_title', 'g.id as grade_id', 'g.title as grade_title', 'g.level', 'g.stage_id', 'bt.track_id', 't.title as track_title')
            ->orderBy('g.level')->orderBy('s.title')->orderBy('t.title')->get()->map(fn (object $placement): array => (array) $placement)->all();

        if ($placements === []) {
            $subject = DB::table('subjects as s')->join('grades as g', 'g.id', '=', 's.grade_id')->where('s.id', $record->subject_id)
                ->select('s.id as subject_id', 's.title as subject_title', 'g.id as grade_id', 'g.title as grade_title', 'g.level', 'g.stage_id')
                ->first();
            $placements = $subject ? [(array) $subject + ['track_id' => null, 'track_title' => null]] : [];
        }

        return [...(array) $record, 'study_url' => $this->studyUrl($request, $record), 'placements' => $placements];
    }

    private function studyUrl(Request $request, object $book): string
    {
        // Textbook PDFs are public educational resources. The endpoint serves the
        // local PDF when available and falls back to the official source URL.
        return url('/api/v1/public/library/'.$book->id.'/read');
    }

    private function accessibleBook(IdentityContext $actor, int $book): object
    {
        $q = DB::table('textbooks as b')
            ->leftJoin('subjects as s', 's.id', '=', 'b.subject_id')
            ->leftJoin('grades as g', 'g.id', '=', 's.grade_id')
            ->leftJoin('textbook_tracks as bt', 'bt.textbook_id', '=', 'b.id')
            ->where('b.id', $book);
        if ($actor->role !== Role::Admin) {
            $q->whereNotNull('b.subject_id')->where(fn (Builder $classified) => $classified->where('g.level', '<', 10)->orWhereNotNull('bt.track_id'));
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
        $relative = preg_replace('#^/?docs/book/#', '', $storagePath);
        if (! is_string($relative) || $relative === '') {
            return null;
        }

        // Releases expose the persistent book directory through current/docs/book.
        // The second root keeps old installations working while that symlink is
        // being repaired, without allowing arbitrary paths outside the book store.
        $roots = [
            dirname(base_path()).'/docs/book',
            dirname(dirname(base_path())).'/shared/book',
        ];
        foreach ($roots as $root) {
            $allowed = realpath($root);
            $candidate = realpath($root.'/'.$relative);
            if ($allowed && $candidate && is_file($candidate) && str_starts_with($candidate, $allowed.DIRECTORY_SEPARATOR)) {
                return $candidate;
            }
        }

        return null;
    }

    public function removeGrade(Request $request, int|string $book, int|string $grade): JsonResponse
    {
        IdentityContext::from($request)->allow(Role::Admin);
        $bookId = (int) $book;
        $gradeId = (int) $grade;
        DB::transaction(function () use ($bookId, $gradeId): void {
            abort_unless(DB::table('textbooks')->where('id', $bookId)->lockForUpdate()->exists(), 404);
            $removed = DB::table('textbooks')->where('id', $bookId)
                ->whereIn('subject_id', DB::table('subjects')->where('grade_id', $gradeId)->select('id'))
                ->update(['subject_id' => null]);
            abort_unless($removed > 0, 404);
            DB::table('textbook_tracks')->where('textbook_id', $bookId)->delete();
        });

        return response()->json(['message' => 'کتاب از پایه حذف شد.']);
    }

    public function moveGrade(Request $request, int|string $book, int|string $grade): JsonResponse
    {
        IdentityContext::from($request)->allow(Role::Admin);
        $bookId = (int) $book;
        $gradeId = (int) $grade;
        $data = $request->validate(['grade_id' => 'required|integer|exists:grades,id', 'subject_id' => 'required|integer|exists:subjects,id']);
        abort_if((int) $data['grade_id'] === $gradeId, 422);
        DB::transaction(function () use ($bookId, $data): void {
            $record = DB::table('textbooks')->where('id', $bookId)->lockForUpdate()->first();
            abort_unless($record, 404);
            $target = DB::table('grades')->where('id', $data['grade_id'])->first();
            abort_unless($target, 422);
            abort_unless((int) DB::table('subjects')->where('id', $data['subject_id'])->where('grade_id', $data['grade_id'])->exists(), 422);
            DB::table('textbooks')->where('id', $bookId)->update(['subject_id' => $data['subject_id']]);
            DB::table('textbook_tracks')->where('textbook_id', $bookId)->delete();
            if ((int) $target->level >= 10) {
                DB::table('textbooks')->where('id', $bookId)->update(['published' => false]);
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
                        $tracks->whereNull('bt.track_id')->orWhereExists(function (Builder $offered) use ($school): void {
                            $offered->selectRaw('1')->from('school_grade_tracks as sgt')->where('sgt.school_id', $school)->whereColumn('sgt.grade_id', 'g.id')->whereColumn('sgt.track_id', 'bt.track_id');
                        });
                    });
            });

            return;
        }
        $q->whereExists(function (Builder $allowed) use ($actor, $school): void {
            $allowed->selectRaw('1')->from('classrooms as c')->where('c.school_id', $school)->where('c.state', 'active')->whereColumn('c.grade_id', 'g.id')
                ->where(fn (Builder $track) => $track->whereNull('bt.track_id')->orWhereColumn('bt.track_id', 'c.track_id'));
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
