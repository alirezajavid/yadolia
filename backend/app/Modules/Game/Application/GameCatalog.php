<?php

declare(strict_types=1);

namespace App\Modules\Game\Application;

use App\Modules\Curriculum\Application\CatalogService;
use App\Modules\Game\Domain\Arithmetic;
use App\Modules\Reward\Application\Rewards;
use App\Modules\Subscription\Application\Entitlements;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GameCatalog
{
    public function __construct(private Entitlements $entitlements, private CatalogService $curriculum) {}

    private function author(IdentityContext $actor): void
    {
        $actor->allow(Role::Admin, Role::Teacher);
    }

    public function available(IdentityContext $actor)
    {
        $actor->allow(Role::Admin, Role::Teacher, Role::Manager);
        $q = DB::table('games as g');
        if ($actor->role === Role::Admin) {
            $q->where('g.scope', 'global');
        } else {
            $q->where(function ($q) use ($actor) {
                $q->where('g.scope', 'global')->orWhere(function ($q) use ($actor) {
                    $q->where('g.owner_school_id', $actor->school())->where(function ($q) use ($actor) {
                        $q->where('g.scope', 'school')->orWhere('g.owner_user_id', $actor->userId);
                    });
                });
            });
        }

        return $q;
    }

    public function index(IdentityContext $actor)
    {
        $q = $this->available($actor)->join('game_versions as v', 'v.game_id', '=', 'g.id')->select('g.id', 'g.scope', 'v.id as version_id', 'v.version', 'v.title', 'v.subject_id', 'v.published_at');
        if ($actor->role !== Role::Admin) {
            $q->where(fn ($q) => $q->whereNotNull('v.published_at')->orWhere('g.owner_user_id', $actor->userId));
        }

        $q->selectRaw('CASE WHEN g.owner_user_id = ? THEN 1 ELSE 0 END as can_edit', [$actor->userId]);

        return $q->orderByDesc('v.created_at')->paginate(50);
    }

    public function published(IdentityContext $actor, string $version): object
    {
        $row = $this->available($actor)->join('game_versions as v', 'v.game_id', '=', 'g.id')->where('v.id', $version)->whereNotNull('v.published_at')->select('v.*', 'g.scope', 'g.owner_school_id', 'g.owner_user_id')->first();
        abort_unless($row, 404);

        return $row;
    }

    private function own(IdentityContext $actor, string $game): object
    {
        $this->author($actor);
        $q = DB::table('games')->where('id', $game);
        if ($actor->role === Role::Admin) {
            $q->where('scope', 'global');
        } else {
            $q->where('owner_school_id', $actor->school())->where('owner_user_id', $actor->userId);
        }
        $g = $q->lockForUpdate()->first();
        abort_unless($g, 404);

        return $g;
    }

    private function append(object $game, array $data): string
    {
        abort_unless(DB::table('subjects')->where('id', $data['subject_id'])->exists(), 422);
        abort_unless($data['assessment']['accuracy_weight'] + $data['assessment']['speed_weight'] === 100, 422, 'مجموع وزن ارزیابی باید ۱۰۰ باشد.');
        abort_if($data['assessment']['mode'] === 'free_play' && count($data['stages']) > 1, 422, 'تمرین آزاد فقط یک مرحله دارد.');
        $id = (string) Str::ulid();
        $definition = ['schema_version' => 1, 'assessment' => $data['assessment'], 'reward' => $data['reward'] ?? Rewards::DEFAULT_PROFILE, 'theme' => $data['theme'], 'stages' => $data['stages']];
        DB::table('game_versions')->insert(['id' => $id, 'game_id' => $game->id, 'version' => (int) DB::table('game_versions')->where('game_id', $game->id)->max('version') + 1, 'title' => $data['title'], 'description' => $data['description'] ?? null, 'subject_id' => $data['subject_id'], 'definition_json' => json_encode($definition, JSON_THROW_ON_ERROR), 'content_hash' => hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR)), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($data['stages'] as $position => $stage) {
            abort_if(count(array_unique($stage['question_version_ids'])) !== count($stage['question_version_ids']), 422, 'سوال تکراری در مرحله.');
            $generator = $stage['generator'] ?? null;
            $candidateCount = 0;
            if ($generator) {
                abort_unless($this->curriculum->publishedSkill($generator['skill_version_id']), 422, 'مهارت مولد معتبر نیست.');
                $candidates = (new Arithmetic)->candidates($generator);
                $candidateCount = count($candidates);
                abort_unless($candidateCount > 0, 422, 'محدوده مولد فاقد سوال معتبر است.');
                $keys = array_column($candidates, 'concept_key');
                foreach ($generator['concept_skills'] ?? [] as $concept => $skill) {
                    abort_unless(in_array($concept, $keys, true) && $this->curriculum->publishedSkill($skill), 422, 'نگاشت مفهوم نامعتبر است.');
                }
                abort_if($data['assessment']['speed_weight'] > 0 && ! ($generator['expected_time_ms'] ?? null), 422);
            }
            // In v1 a stage chooses either a bank or a generator; mixed mechanics can be across stages.
            abort_if($generator && $stage['question_version_ids'], 422, 'مرحله باید بانک یا مولد داشته باشد.');
            abort_if($stage['question_count'] > count($stage['question_version_ids']) + $candidateCount, 422);
            $stageId = (string) Str::ulid();
            $rules = $stage;
            unset($rules['title'],$rules['question_version_ids']);
            DB::table('game_stages')->insert(['id' => $stageId, 'game_version_id' => $id, 'position' => $position + 1, 'title' => $stage['title'], 'rules_json' => json_encode($rules, JSON_THROW_ON_ERROR)]);
            foreach ($stage['question_version_ids'] as $qid) {
                $q = DB::table('question_versions as v')->join('questions as q', 'q.id', '=', 'v.question_id')->where('v.id', $qid)->whereNotNull('v.published_at')->select('v.expected_time_ms', 'q.scope', 'q.owner_school_id', 'q.owner_user_id')->first();
                abort_unless($q, 422, 'سوال منتشر شده معتبر نیست.');
                $visible = $q->scope === 'global' || ($game->scope !== 'global' && $q->owner_school_id === $game->owner_school_id && ($q->scope === 'school' || ($game->scope === 'private' && $q->owner_user_id === $game->owner_user_id)));
                abort_unless($visible, 422, 'دامنه انتشار سوال با بازی سازگار نیست.');
                abort_if($data['assessment']['speed_weight'] > 0 && ! $q->expected_time_ms, 422, 'زمان مورد انتظار همه سوالات لازم است.');
                DB::table('game_stage_questions')->insert(['stage_id' => $stageId, 'question_version_id' => $qid]);
            }
        }

        return $id;
    }

    public function create(IdentityContext $actor, array $data): array
    {
        $this->author($actor);
        abort_unless($actor->role === Role::Admin ? $data['scope'] === 'global' : in_array($data['scope'], ['private', 'school'], true), 403);

        return DB::transaction(function () use ($actor, $data) {
            if ($actor->role === Role::Teacher) {
                $this->entitlements->lock($actor->school());
            }
            $g = ['id' => (string) Str::ulid(), 'owner_school_id' => $actor->schoolId, 'owner_user_id' => $actor->userId, 'scope' => $data['scope'], 'created_at' => now(), 'updated_at' => now()];
            DB::table('games')->insert($g);

            return ['id' => $g['id'], 'version_id' => $this->append((object) $g, $data)];
        });
    }

    public function revise(IdentityContext $actor, string $game, array $data): string
    {
        return DB::transaction(function () use ($actor, $game, $data) {
            $this->author($actor);
            if ($actor->role === Role::Teacher) {
                $this->entitlements->lock($actor->school());
            }

            return $this->append($this->own($actor, $game), $data);
        });
    }

    public function publish(IdentityContext $actor, string $game, string $version): void
    {
        DB::transaction(function () use ($actor, $game, $version) {
            $this->author($actor);
            if ($actor->role === Role::Teacher) {
                $this->entitlements->lock($actor->school());
            }$this->own($actor, $game);
            $v = DB::table('game_versions')->where('id', $version)->where('game_id', $game)->first();
            abort_unless($v, 404);
            abort_if($v->published_at, 409);
            DB::table('game_versions')->where('id', $version)->update(['published_at' => now(), 'updated_at' => now()]);
        });
    }

    public function details(IdentityContext $actor, string $version): array
    {
        $v = $this->available($actor)->join('game_versions as v', 'v.game_id', '=', 'g.id')->where('v.id', $version)->select('v.*', 'g.scope', 'g.owner_user_id')->first();
        abort_unless($v && ($v->published_at || $actor->role === Role::Admin || $v->owner_user_id === $actor->userId), 404);

        return ['id' => $v->id, 'game_id' => $v->game_id, 'version' => $v->version, 'title' => $v->title, 'description' => $v->description, 'scope' => $v->scope, 'subject_id' => $v->subject_id, 'published_at' => $v->published_at, 'definition' => json_decode($v->definition_json, true)];
    }

    public function deleteDraft(IdentityContext $actor, string $game, string $version): void
    {
        $actor->allow(Role::Admin);
        DB::transaction(function () use ($actor, $game, $version): void {
            $this->own($actor, $game);
            $row = DB::table('game_versions')->where('game_id', $game)->where('id', $version)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->published_at, 409, 'نسخه منتشرشده قابل حذف نیست.');
            $stages = DB::table('game_stages')->where('game_version_id', $version)->pluck('id');
            DB::table('game_stage_questions')->whereIn('stage_id', $stages)->delete();
            DB::table('game_stages')->where('game_version_id', $version)->delete();
            DB::table('game_versions')->where('id', $version)->delete();
            if (! DB::table('game_versions')->where('game_id', $game)->exists()) {
                DB::table('games')->where('id', $game)->delete();
            }
        });
    }
}
