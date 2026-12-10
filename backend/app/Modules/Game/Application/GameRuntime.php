<?php

declare(strict_types=1);

namespace App\Modules\Game\Application;

use App\Modules\Adaptive\Application\AdaptiveSelection;
use App\Modules\Assessment\Application\Assessment;
use App\Modules\Assignment\Application\AssignmentService;
use App\Modules\Game\Domain\Arithmetic;
use App\Modules\Game\Domain\EngineRegistry;
use App\Modules\Progression\Application\Progression;
use App\Modules\Review\Application\ReviewScheduler;
use App\Modules\Reward\Application\Rewards;
use App\Modules\Subscription\Application\Entitlements;
use App\Shared\Auth\IdentityContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GameRuntime
{
    public function __construct(private AssignmentService $assignments, private Entitlements $entitlements, private EngineRegistry $engines, private Assessment $assessment, private Progression $progression, private AdaptiveSelection $adaptive, private ReviewScheduler $reviews, private Rewards $rewards) {}

    private function nowMs(): string
    {
        return now()->format('Y-m-d H:i:s.v');
    }

    private function session(IdentityContext $actor, string $id): object
    {
        $student = $this->assignments->studentId($actor);
        $row = DB::table('game_sessions')->where('school_id', $actor->school())->where('student_id', $student)->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function itemView(object $item): array
    {
        return ['id' => $item->id, 'position' => $item->position, 'kind' => $item->kind, 'engine_version' => $item->engine_version, 'prompt' => json_decode($item->prompt_json, true)];
    }

    public function start(IdentityContext $actor, string $assignment, string $stageId, string $key): array
    {
        return DB::transaction(function () use ($actor, $assignment, $stageId, $key) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            $a = $this->assignments->studentAssignment($actor, $assignment, true);
            $student = $this->assignments->studentId($actor);
            $stage = DB::table('game_stages')->where('id', $stageId)->where('game_version_id', $a->game_version_id)->first();
            abort_unless($stage, 404);
            abort_unless(DB::table('game_stage_progress')->where('school_id', $school)->where('assignment_id', $assignment)->where('student_id', $student)->where('stage_id', $stageId)->exists(), 409, 'مرحله هنوز باز نشده است.');
            $prior = DB::table('game_start_requests as r')->join('game_sessions as s', 's.id', '=', 'r.session_id')->where('r.school_id', $school)->where('r.assignment_id', $assignment)->where('r.student_id', $student)->where('r.request_id', $key)->select('s.*')->first();
            if ($prior) {
                abort_unless($prior->stage_id === $stageId, 409);

                return ['id' => $prior->id, 'state' => $prior->state];
            }
            $q = DB::table('game_sessions')->where('school_id', $school)->where('assignment_id', $assignment)->where('student_id', $student)->where('stage_id', $stageId);
            $active = (clone $q)->where('state', 'active')->first();
            if ($active) {
                DB::table('game_start_requests')->insert(['school_id' => $school, 'assignment_id' => $assignment, 'student_id' => $student, 'request_id' => $key, 'session_id' => $active->id]);

                return ['id' => $active->id, 'state' => $active->state];
            }
            $attempt = (int) $q->max('attempt') + 1;
            abort_if($attempt > 65535 || ($a->attempt_limit !== null && $attempt > $a->attempt_limit), 409, 'تعداد تلاش مجاز پایان یافته است.');
            $id = (string) Str::ulid();
            $rules = json_decode($stage->rules_json, true);
            $questions = DB::table('game_stage_questions as g')->join('question_versions as v', 'v.id', '=', 'g.question_version_id')->join('questions as q', 'q.id', '=', 'v.question_id')->where('g.stage_id', $stageId)->select('v.*', 'q.kind')->get()->all();
            $profile = json_decode($a->definition_json, true)['assessment'];
            $questions = $this->adaptive->choose($school, $student, $questions, $rules['question_count'], $profile['adaptive'] ?? null);
            $generated = [];
            if (isset($rules['generator'])) {
                $generator = $rules['generator'];
                $pool = (new Arithmetic)->candidates($generator);
                shuffle($pool);
                if ($profile['adaptive']['enabled'] ?? false) {
                    $history = DB::table('game_session_items as i')->join('game_sessions as s', 's.id', '=', 'i.session_id')
                        ->where('i.school_id', $school)->where('s.school_id', $school)->where('s.student_id', $student)->where('s.state', 'completed')->whereNotNull('s.accuracy_bp')->whereNotNull('i.concept_key')
                        ->where('i.answered_at', '>=', now()->subDays(30))->groupBy('i.concept_key')->select('i.concept_key')->selectRaw('SUM(CASE WHEN i.correct THEN 0 ELSE 1 END) AS errors, COUNT(*) AS attempts')->get()->keyBy('concept_key');
                    $weak = [];
                    $other = [];
                    foreach ($pool as $candidate) {
                        $h = $history->get($candidate['concept_key']);
                        if ($h && $h->errors > 0 && $h->errors * 100 / $h->attempts >= 20) {
                            $weak[] = $candidate;
                        } else {
                            $other[] = $candidate;
                        }
                    }
                    $n = (int) ceil($rules['question_count'] * ($profile['adaptive']['weak'] ?? 60) / 100);
                    $generated = array_splice($weak, 0, $n);
                    $generated = array_merge($generated, array_splice($other, 0, max(0, $rules['question_count'] - count($generated))));
                    $generated = array_merge($generated, array_splice($weak, 0, max(0, $rules['question_count'] - count($generated))));
                    shuffle($generated);
                } else {
                    $generated = array_slice($pool, 0, $rules['question_count']);
                }
            }

            DB::table('game_sessions')->insert(['id' => $id, 'school_id' => $school, 'assignment_id' => $assignment, 'student_id' => $student, 'stage_id' => $stageId, 'attempt' => $attempt, 'start_key' => $key, 'started_at' => $this->nowMs()]);
            DB::table('game_start_requests')->insert(['school_id' => $school, 'assignment_id' => $assignment, 'student_id' => $student, 'request_id' => $key, 'session_id' => $id]);
            foreach ($questions as $i => $q) {
                $prompt = json_decode($q->prompt_json, true);
                if (in_array($q->kind, ['multiple_choice', 'sequencing', 'matching', 'classification'], true)) {
                    shuffle($prompt['options']);
                }
                if (isset($prompt['items'])) {
                    shuffle($prompt['items']);
                }
                $skills = DB::table('question_version_skills')->where('question_version_id', $q->id)->get(['skill_version_id', 'weight_bp'])->all();
                DB::table('game_session_items')->insert(['id' => (string) Str::ulid(), 'school_id' => $school, 'session_id' => $id, 'question_version_id' => $q->id, 'position' => $i + 1, 'prompt_json' => json_encode($prompt, JSON_THROW_ON_ERROR), 'answer_spec_json' => $q->answer_spec_json, 'kind' => $q->kind, 'expected_time_ms' => $q->expected_time_ms, 'difficulty' => $q->difficulty, 'concept_key' => $q->concept_key, 'skills_json' => json_encode($skills, JSON_THROW_ON_ERROR)]);
            }

            foreach ($generated as $i => $q) {
                DB::table('game_session_items')->insert(['id' => (string) Str::ulid(), 'school_id' => $school, 'session_id' => $id, 'question_version_id' => null, 'position' => $i + 1, 'prompt_json' => json_encode($q['prompt'], JSON_THROW_ON_ERROR), 'answer_spec_json' => json_encode($q['answer_spec'], JSON_THROW_ON_ERROR), 'kind' => 'arithmetic', 'expected_time_ms' => $rules['generator']['expected_time_ms'] ?? null, 'difficulty' => $rules['generator']['difficulty'], 'concept_key' => $q['concept_key'], 'variant_key' => $q['variant_key'], 'skills_json' => json_encode([['skill_version_id' => $q['skill_version_id'], 'weight_bp' => 10000]], JSON_THROW_ON_ERROR)]);
            }

            return ['id' => $id, 'state' => 'active'];
        });
    }

    public function next(IdentityContext $actor, string $id): array
    {
        return DB::transaction(function () use ($actor, $id) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            $s = $this->session($actor, $id);
            $a = $this->assignments->studentAssignment($actor, $s->assignment_id, true);
            $profile = json_decode($a->definition_json, true)['assessment'];
            if ($s->state === 'completed') {
                return $this->completedView($s, $profile);
            }
            $item = DB::table('game_session_items')->where('school_id', $school)->where('session_id', $id)->whereNull('answered_at')->orderBy('position')->lockForUpdate()->first();
            if (! $item) {
                return ['state' => 'ready_to_complete'];
            }
            if (! $item->served_at) {
                DB::table('game_session_items')->where('school_id', $school)->where('id', $item->id)->update(['served_at' => $this->nowMs()]);
            }

            return ['state' => 'active', 'item' => $this->itemView($item), 'total' => DB::table('game_session_items')->where('school_id', $school)->where('session_id', $id)->count(), 'theme' => json_decode($a->definition_json, true)['theme']];
        });
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => $this->canonical($v), $value);
    }

    public function event(IdentityContext $actor, string $id, array $event): array
    {
        return DB::transaction(function () use ($actor, $id, $event) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            $s = $this->session($actor, $id);
            $a = $this->assignments->studentAssignment($actor, $s->assignment_id);
            $hash = hash('sha256', json_encode($this->canonical($event), JSON_THROW_ON_ERROR));
            $prior = DB::table('game_performance_events')->where('id', $event['eventId'])->where('school_id', $school)->first();
            if ($prior) {
                abort_unless($prior->session_id === $id && hash_equals($prior->payload_hash, $hash), 409, 'شناسه رویداد قبلاً استفاده شده است.');

                return json_decode($prior->response_json, true);
            }
            $a = $this->assignments->studentAssignment($actor, $s->assignment_id, true);
            $profile = json_decode($a->definition_json, true)['assessment'];
            abort_unless($s->state === 'active' || $event['type'] === 'session.complete_requested', 409, 'جلسه پایان یافته است.');
            $item = null;
            if ($event['type'] === 'session.complete_requested') {
                $response = $this->complete($s, $profile, json_decode($a->definition_json, true)['reward'] ?? ['enabled' => false]);
            } else {
                $item = DB::table('game_session_items')->where('school_id', $school)->where('session_id', $id)->whereNull('answered_at')->orderBy('position')->lockForUpdate()->first();
                abort_unless($item && $item->served_at && $item->id === ($event['itemId'] ?? null), 409, 'سوال فعال نیست.');
                if ($event['type'] === 'answer.submitted') {
                    $answer = $event['payload']['answer'];
                    $prompt = json_decode($item->prompt_json, true);
                    $spec = json_decode($item->answer_spec_json, true);
                    // Validate shape against public option IDs; correctness is never supplied by the client.
                    $valid = $this->engines->get($item->kind)->isValidQuestion($prompt, $answer);
                    abort_unless($valid, 422, 'پاسخ ساختار معتبر ندارد.');
                    $correct = $this->engines->get($item->kind)->grade($spec, $answer);
                    $elapsed = max(1, (int) Carbon::parse($item->served_at)->diffInMilliseconds(now()));
                    $validTime = (bool) $item->timing_valid && $elapsed <= 1800000;
                    DB::table('game_session_items')->where('school_id', $school)->where('id', $item->id)->update(['answered_at' => $this->nowMs(), 'active_ms' => $validTime ? $elapsed : null, 'timing_valid' => $validTime, 'submitted_json' => json_encode($answer, JSON_THROW_ON_ERROR), 'correct' => $correct]);
                    $response = ['itemId' => $item->id, 'attempt' => 1, 'accepted' => true, 'feedback' => ['kind' => 'encouragement', 'messageKey' => 'game.keepGoing'], 'display' => ['gameScoreDelta' => 1], 'sessionStatus' => 'active'];
                    if ($profile['mode'] === 'explicit' || $profile['mode'] === 'free_play') {
                        $response['display']['correct'] = $correct;
                    }
                } else {
                    // A client-reported interruption never improves speed: exclude its timing rather than subtract untrusted durations.
                    if (in_array($event['type'], ['activity.paused', 'activity.resumed'], true)) {
                        DB::table('game_session_items')->where('school_id', $school)->where('id', $item->id)->update(['timing_valid' => false]);
                    }
                    $response = ['accepted' => true, 'sessionStatus' => 'active'];
                }
            }
            abort_unless(DB::table('game_performance_events')->insertOrIgnore(['id' => $event['eventId'], 'school_id' => $school, 'session_id' => $id, 'item_id' => $item?->id, 'type' => $event['type'] === 'answer.submitted' ? 'answer.graded' : $event['type'], 'payload_hash' => $hash, 'response_json' => json_encode($response, JSON_THROW_ON_ERROR), 'occurred_at' => $this->nowMs()]) === 1, 409, 'شناسه رویداد قبلاً استفاده شده است.');

            return $response;
        });
    }

    private function complete(object $s, array $profile, array $rewardProfile): array
    {
        if ($s->state === 'completed') {
            return $this->completedView($s, $profile);
        }
        $items = DB::table('game_session_items')->where('school_id', $s->school_id)->where('session_id', $s->id)->orderBy('position')->get()->all();
        abort_if(count($items) === 0 || count(array_filter($items, fn ($i) => $i->answered_at !== null)) !== count($items), 409, 'همه سوالات هنوز پایان نیافته‌اند.');
        $result = $this->assessment->calculate($items, $profile);
        $stage = DB::table('game_stages')->where('id', $s->stage_id)->first();
        $rules = json_decode($stage->rules_json, true);
        $success = $this->progression->successful($result, $rules);
        DB::table('game_sessions')->where('school_id', $s->school_id)->where('id', $s->id)->update([...$result, 'state' => 'completed', 'completed_at' => $this->nowMs(), 'stage_success' => $success]);
        if ($profile['mode'] !== 'free_play') {
            foreach ($items as $item) {
                foreach (json_decode($item->skills_json, true) as $skill) {
                    DB::table('skill_evidence')->insert(['id' => (string) Str::ulid(), 'school_id' => $s->school_id, 'student_id' => $s->student_id, 'session_id' => $s->id, 'item_id' => $item->id, 'skill_version_id' => $skill['skill_version_id'], 'weight_bp' => $skill['weight_bp'], 'correct' => $item->correct, 'active_ms' => $item->active_ms, 'observed_at' => $item->answered_at]);
                }
            }
            $this->reviews->onCompletion($s, $items, $profile['review_intervals'] ?? ReviewScheduler::INTERVALS);
            if ($success) {
                $this->progression->apply($s, $stage, $rules);
            }
        }
        $this->rewards->grant($s, $rewardProfile);
        $row = DB::table('game_sessions')->where('school_id', $s->school_id)->where('id', $s->id)->first();

        return $this->completedView($row, $profile);
    }

    private function completedView(object $s, array $profile): array
    {
        $view = ['state' => 'completed', 'game_score' => (int) $s->game_score, 'reward' => $this->rewards->forSession($s)];
        if ($profile['mode'] === 'explicit') {
            $view += ['accuracy_bp' => $s->accuracy_bp, 'speed_bp' => $s->speed_bp, 'educational_bp' => $s->educational_bp];
        }

        return $view;
    }
}
