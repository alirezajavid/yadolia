<?php

declare(strict_types=1);

namespace App\Modules\QuestionBank\Application;

use App\Modules\Curriculum\Application\CatalogService;
use App\Modules\Game\Domain\EngineRegistry;
use App\Modules\Subscription\Application\Entitlements;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Support\Facades\DB;

final class QuestionService
{
    public function __construct(private EngineRegistry $engines, private CatalogService $catalog, private Entitlements $entitlements) {}

    private function author(IdentityContext $actor): void
    {
        $actor->allow(Role::Admin, Role::Teacher);
    }

    private function available(IdentityContext $actor)
    {
        $this->author($actor);
        $q = DB::table('questions as q');
        if ($actor->role === Role::Admin) {
            $q->where('q.scope', 'global');
        } else {
            $q->where(function ($q) use ($actor) {
                $q->where(function ($q) use ($actor) {
                    $q->where('q.owner_school_id', $actor->school())->where('q.owner_user_id', $actor->userId);
                })
                    ->orWhere(function ($q) use ($actor) {
                        $q->where('q.owner_school_id', $actor->school())->where('q.scope', 'school')->whereExists(fn ($q) => $q->selectRaw('1')->from('question_versions as v')->whereColumn('v.question_id', 'q.id')->whereNotNull('v.published_at'));
                    })
                    ->orWhere(function ($q) {
                        $q->where('q.scope', 'global')->whereExists(fn ($q) => $q->selectRaw('1')->from('question_versions as v')->whereColumn('v.question_id', 'q.id')->whereNotNull('v.published_at'));
                    });
            });
        }

        return $q;
    }

    public function list(IdentityContext $actor)
    {
        return $this->available($actor)->select('q.id', 'q.kind', 'q.scope', 'q.created_at')->orderByDesc('q.created_at')->paginate(50);
    }

    public function versionIndex(IdentityContext $actor, array $filters = [])
    {
        $q = $this->available($actor)->join('question_versions as v', 'v.question_id', '=', 'q.id');
        $q->join('subjects as s', 's.id', '=', 'q.subject_id')->join('grades as g', 'g.id', '=', 's.grade_id');
        if ($actor->role !== Role::Admin) {
            $q->where(fn ($q) => $q->whereNotNull('v.published_at')->orWhere('q.owner_user_id', $actor->userId));
        }
        if (isset($filters['grade_id'])) {
            $q->where('g.id', $filters['grade_id']);
        }
        if (isset($filters['subject_id'])) {
            $q->where('s.id', $filters['subject_id']);
        }

        return $q->select('v.id', 'q.id as question_id', 'q.system_id', 'q.subject_id', 's.title as subject_title', 'g.id as grade_id', 'g.title as grade_title', 'q.kind', 'q.scope', 'v.version', 'v.difficulty', 'v.published_at', 'v.expected_time_ms', 'v.prompt_json')
            ->selectRaw('CASE WHEN q.owner_user_id = ? THEN 1 ELSE 0 END as can_edit', [$actor->userId])
            ->orderByDesc('v.created_at')->paginate((int) ($filters['per_page'] ?? 50))->through(function ($row) {
                $row->title = json_decode($row->prompt_json, true, 512, JSON_THROW_ON_ERROR)['text'];
                unset($row->prompt_json);

                return $row;
            });

    }

    private function own(IdentityContext $actor, string $id): object
    {
        $this->author($actor);
        $q = DB::table('questions')->where('id', $id);
        if ($actor->role === Role::Admin) {
            $q->where('scope', 'global');
        } else {
            $q->where('owner_school_id', $actor->school())->where('owner_user_id', $actor->userId);
        }
        $question = $q->lockForUpdate()->first();
        abort_unless($question, 404);

        return $question;
    }

    private function append(object $question, array $data): string
    {
        if (isset($data['subject_id'])) {
            abort_unless((int) $data['subject_id'] === (int) $question->subject_id, 422, 'درس سؤال پس از ایجاد قابل تغییر نیست.');
        }
        $engine = $this->engines->get($question->kind);
        abort_unless($engine->isValidQuestion($data['prompt'], $data['answer_spec']), 422, 'ساختار سوال یا پاسخ معتبر نیست.');
        $skills = $data['skills'];
        $ids = array_column($skills, 'skill_version_id');
        $weights = array_column($skills, 'weight_bp');
        abort_unless(count(array_unique($ids)) === count($ids) && array_sum($weights) === 10000, 422, 'وزن مهارت‌ها باید مجموعاً ۱۰۰۰۰ باشد.');
        foreach ($ids as $id) {
            abort_unless($this->catalog->publishedSkill($id), 422, 'مهارت منتشر نشده یا نامعتبر است.');
            abort_unless(DB::table('skill_versions as sv')->join('skills as s', 's.id', '=', 'sv.skill_id')->where('sv.id', $id)->where('s.subject_id', $question->subject_id)->where('s.system_id', $question->system_id)->exists(), 422, 'مهارت با درس سؤال سازگار نیست.');
        }
        $id = (string) DB::table('question_versions')->insertGetId([
            'question_id' => $question->id, 'version' => (int) DB::table('question_versions')->where('question_id', $question->id)->max('version') + 1,
            'prompt_json' => json_encode($data['prompt'], JSON_THROW_ON_ERROR), 'answer_spec_json' => json_encode($data['answer_spec'], JSON_THROW_ON_ERROR),
            'explanation' => $data['explanation'] ?? null, 'difficulty' => $data['difficulty'], 'expected_time_ms' => $data['expected_time_ms'] ?? null,
            'concept_key' => $data['concept_key'] ?? null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($skills as $skill) {
            DB::table('question_version_skills')->insert(['question_version_id' => $id, ...$skill]);
        }

        return $id;
    }

    public function create(IdentityContext $actor, array $data): array
    {
        $this->author($actor);
        abort_unless($actor->role === Role::Admin ? $data['scope'] === 'global' : in_array($data['scope'], ['private', 'school'], true), 403);
        $systemId = DB::table('skill_versions as sv')->join('skills as s', 's.id', '=', 'sv.skill_id')->where('sv.id', $data['skills'][0]['skill_version_id'])->value('s.system_id');
        abort_unless($systemId, 422, 'نظام آموزشی مهارت پیدا نشد.');
        abort_unless(DB::table('subjects')->where('id', $data['subject_id'])->exists(), 422, 'درس سؤال معتبر نیست.');

        return DB::transaction(function () use ($actor, $data, $systemId) {
            if ($actor->role === Role::Teacher) {
                $this->entitlements->lock($actor->school());
            }
            $question = ['system_id' => $systemId, 'subject_id' => $data['subject_id'], 'scope' => $data['scope'], 'kind' => $data['kind'], 'owner_school_id' => $actor->schoolId, 'owner_user_id' => $actor->userId, 'created_at' => now(), 'updated_at' => now()];
            $id = (string) DB::table('questions')->insertGetId($question);
            $question['id'] = $id;

            return ['id' => $id, 'version_id' => $this->append((object) $question, $data)];
        });
    }

    public function revise(IdentityContext $actor, string $question, array $data): string
    {
        return DB::transaction(function () use ($actor, $question, $data) {
            $this->author($actor);
            if ($actor->role === Role::Teacher) {
                $this->entitlements->lock($actor->school());
            }

            return $this->append($this->own($actor, $question), $data);
        });
    }

    public function publish(IdentityContext $actor, string $question, string $version): void
    {
        DB::transaction(function () use ($actor, $question, $version) {
            $this->author($actor);
            if ($actor->role === Role::Teacher) {
                $this->entitlements->lock($actor->school());
            }
            $this->own($actor, $question);
            $row = DB::table('question_versions')->where('question_id', $question)->where('id', $version)->first();
            abort_unless($row, 404);
            abort_if($row->published_at, 409);
            DB::table('question_versions')->where('id', $version)->update(['published_at' => now(), 'updated_at' => now()]);
        });
    }

    public function versions(IdentityContext $actor, string $question)
    {
        $this->author($actor);
        $q = DB::table('questions')->where('id', $question)->first();
        abort_unless($q, 404);
        $own = $actor->role === Role::Admin ? $q->scope === 'global' : ($q->owner_school_id === $actor->school() && $q->owner_user_id === $actor->userId);
        $shared = $actor->role === Role::Teacher && ($q->scope === 'global' || ($q->scope === 'school' && $q->owner_school_id === $actor->school()));
        abort_unless($own || $shared, 404);
        $versions = DB::table('question_versions')->where('question_id', $question);
        if (! $own) {
            $versions->whereNotNull('published_at');
        }

        return $versions->select('id', 'version', 'difficulty', 'published_at')->orderByDesc('version')->paginate(50);
    }

    public function version(IdentityContext $actor, string $question, string $version): array
    {
        $this->author($actor);
        $q = DB::table('questions')->where('id', $question)->first();
        abort_unless($q, 404);
        $own = $actor->role === Role::Admin ? $q->scope === 'global' : ($q->owner_school_id === $actor->school() && $q->owner_user_id === $actor->userId);
        $shared = $actor->role === Role::Teacher && ($q->scope === 'global' || ($q->scope === 'school' && $q->owner_school_id === $actor->school()));
        abort_unless($own || $shared, 404);
        $v = DB::table('question_versions')->where('question_id', $question)->where('id', $version)->first();
        abort_unless($v && ($own || $v->published_at), 404);
        $subject = DB::table('subjects as s')->join('grades as g', 'g.id', '=', 's.grade_id')->where('s.id', $q->subject_id)->select('s.title as subject_title', 'g.id as grade_id', 'g.title as grade_title')->first();
        $curriculumVersion = DB::table('question_version_skills as qvs')->join('curriculum_nodes as cn', 'cn.skill_version_id', '=', 'qvs.skill_version_id')->where('qvs.question_version_id', $version)->value('cn.version_id');

        return ['id' => $v->id, 'question_id' => $question, 'system_id' => $q->system_id, 'curriculum_version_id' => $curriculumVersion, 'subject_id' => $q->subject_id, 'subject_title' => $subject?->subject_title, 'grade_id' => $subject?->grade_id, 'grade_title' => $subject?->grade_title, 'kind' => $q->kind, 'version' => $v->version, 'prompt' => json_decode($v->prompt_json, true), 'answer_spec' => json_decode($v->answer_spec_json, true), 'explanation' => $v->explanation, 'difficulty' => $v->difficulty, 'expected_time_ms' => $v->expected_time_ms, 'concept_key' => $v->concept_key, 'published_at' => $v->published_at, 'skills' => DB::table('question_version_skills')->where('question_version_id', $version)->get(['skill_version_id', 'weight_bp'])->all()];
    }

    public function deleteDraft(IdentityContext $actor, string $question, string $version): void
    {
        $actor->allow(Role::Admin);
        DB::transaction(function () use ($actor, $question, $version): void {
            $this->own($actor, $question);
            $row = DB::table('question_versions')->where('question_id', $question)->where('id', $version)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->published_at, 409, 'نسخه منتشرشده قابل حذف نیست.');
            DB::table('question_version_skills')->where('question_version_id', $version)->delete();
            DB::table('question_versions')->where('id', $version)->delete();
            if (! DB::table('question_versions')->where('question_id', $question)->exists()) {
                DB::table('questions')->where('id', $question)->delete();
            }
        });
    }
}
