<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Application;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SkillReports
{
    /** Report describes performance on a skill, never the student's personal qualities. */
    public function state(int $observations, int $sessions, int $accuracy, int $timed, ?int $speed): string
    {
        if ($observations < 5 || $sessions < 2) {
            return 'insufficient_data';
        }
        if ($accuracy < 8000) {
            return $timed >= 3 && $speed !== null && $speed >= 8000 ? 'fast_needs_accuracy' : 'needs_practice';
        }
        if ($timed < 3 || $speed === null) {
            return 'accurate_speed_unknown';
        }

        return $speed >= 8000 ? 'accurate_fast' : 'accurate_slow';
    }

    private function evidence(string $school, string $from, string $until): Builder
    {
        return DB::table('skill_evidence as e')->join('game_sessions as s', 's.id', '=', 'e.session_id')
            ->join('game_session_items as i', 'i.id', '=', 'e.item_id')
            ->join('game_assignments as a', 'a.id', '=', 's.assignment_id')
            ->join('game_versions as g', 'g.id', '=', 'a.game_version_id')
            ->join('skill_versions as k', 'k.id', '=', 'e.skill_version_id')
            ->where('e.school_id', $school)->where('s.school_id', $school)->where('i.school_id', $school)->where('a.school_id', $school)
            ->where('s.state', 'completed')->where('e.observed_at', '>=', $from)->where('e.observed_at', '<', $until);
    }

    private function aggregate(Builder $query): array
    {
        return $query->select('e.student_id', 'e.skill_version_id', 'k.title', 'g.subject_id')
            ->selectRaw('COUNT(*) AS observations, COUNT(DISTINCT e.session_id) AS sessions, SUM(e.weight_bp) AS total_weight, SUM(CASE WHEN e.correct = 1 THEN e.weight_bp ELSE 0 END) AS correct_weight, AVG(i.difficulty) AS avg_difficulty')
            ->selectRaw('SUM(CASE WHEN e.correct = 1 AND i.timing_valid = 1 AND i.active_ms > 0 AND i.expected_time_ms > 0 THEN 1 ELSE 0 END) AS timed')
            ->selectRaw('AVG(CASE WHEN e.correct = 1 AND i.timing_valid = 1 AND i.active_ms > 0 AND i.expected_time_ms > 0 THEN CASE WHEN i.active_ms <= i.expected_time_ms THEN 10000 ELSE 10000.0 * i.expected_time_ms / i.active_ms END ELSE NULL END) AS speed')
            ->groupBy('e.student_id', 'e.skill_version_id', 'k.title', 'g.subject_id')
            ->orderBy('e.student_id')->orderBy('g.subject_id')->orderBy('e.skill_version_id')
            ->limit(1001)->get()->map(function ($row) {
                $accuracy = (int) round(10000 * $row->correct_weight / max(1, $row->total_weight));
                $speed = (int) $row->timed >= 3 ? (int) round($row->speed) : null;

                return ['student_id' => $row->student_id, 'skill_version_id' => $row->skill_version_id, 'title' => $row->title, 'subject_id' => $row->subject_id,
                    'observations' => (int) $row->observations, 'sessions' => (int) $row->sessions, 'accuracy_bp' => $accuracy, 'speed_bp' => $speed,
                    'timed_correct_count' => (int) $row->timed, 'average_difficulty' => round((float) $row->avg_difficulty, 2),
                    'state' => $this->state((int) $row->observations, (int) $row->sessions, $accuracy, (int) $row->timed, $speed)];
            })->all();
    }

    public function subjects(IdentityContext $actor, string $class): array
    {
        $actor->allow(Role::Teacher, Role::Manager);
        $school = $actor->school();
        abort_unless(DB::table('classrooms')->where('school_id', $school)->where('id', $class)->exists(), 404);
        $q = DB::table('classroom_subjects as cs')->join('subjects as s', 's.id', '=', 'cs.subject_id')->where('cs.school_id', $school)->where('cs.classroom_id', $class);
        if ($actor->role === Role::Teacher) {
            $q->join('teacher_assignments as ta', 'ta.classroom_subject_id', '=', 'cs.id')->where('ta.school_id', $school)->where('ta.teacher_membership_id', $actor->membershipId)->where('ta.starts_at', '<=', now())->whereNull('ta.ends_at');
        }
        $subjects = $q->select('s.id', 's.title')->distinct()->orderBy('s.title')->get()->all();
        abort_if($actor->role === Role::Teacher && ! $subjects, 404);

        return $subjects;
    }

    public function classroom(IdentityContext $actor, string $class, string $subject, string $from, string $until): array
    {
        $actor->allow(Role::Teacher, Role::Manager);
        $school = $actor->school();
        abort_unless(DB::table('classrooms')->where('school_id', $school)->where('id', $class)->exists(), 404);
        $subjects = DB::table('classroom_subjects as cs')->where('cs.school_id', $school)->where('cs.classroom_id', $class)->where('cs.subject_id', $subject);
        if ($actor->role === Role::Teacher) {
            $subjects->join('teacher_assignments as ta', 'ta.classroom_subject_id', '=', 'cs.id')->where('ta.school_id', $school)->where('ta.teacher_membership_id', $actor->membershipId)->where('ta.starts_at', '<=', now())->whereNull('ta.ends_at');
        }
        abort_unless($subjects->exists(), 404);
        $roster = DB::table('enrollments as e')->join('student_profiles as p', 'p.id', '=', 'e.student_id')->where('e.school_id', $school)->where('p.school_id', $school)->where('e.classroom_id', $class)->whereNull('e.left_at')->where('e.joined_at', '<=', now())->where('p.active', true)->orderBy('p.display_name')->limit(501)->get(['p.id', 'p.display_name'])->all();
        abort_if(count($roster) > 500, 422, 'گزارش این کلاس باید به گروه‌های کوچک‌تر تقسیم شود.');
        $data = $this->aggregate($this->evidence($school, $from, $until)->where('a.classroom_id', $class)->where('g.subject_id', $subject)->whereIn('e.student_id', array_column($roster, 'id')));
        abort_if(count($data) > 1000, 422, 'بازه گزارش را کوچک‌تر انتخاب کنید.');
        $skills = [];
        foreach ($data as $row) {
            $id = $row['skill_version_id'];
            $skills[$id] ??= ['skill_version_id' => $id, 'title' => $row['title'], 'sufficient_students' => 0, 'need_practice_students' => 0];
            if ($row['state'] !== 'insufficient_data') {
                $skills[$id]['sufficient_students']++;
                if (in_array($row['state'], ['needs_practice', 'fast_needs_accuracy'], true)) {
                    $skills[$id]['need_practice_students']++;
                }
            }
        }
        foreach ($skills as &$skill) {
            $skill['insufficient_students'] = count($roster) - $skill['sufficient_students'];
            $skill['suggest_reteach'] = $skill['sufficient_students'] >= max(2, (int) ceil(count($roster) / 2)) && $skill['sufficient_students'] < $skill['need_practice_students'] * 2;
        }unset($skill);

        return ['from' => $from, 'until_exclusive' => $until, 'roster' => $roster, 'skills' => array_values($skills), 'cells' => $data];
    }

    public function child(IdentityContext $actor, string $student, string $from, string $until): array
    {
        $actor->allow(Role::Parent);
        $school = $actor->school();
        abort_unless(DB::table('parent_links as l')->join('student_profiles as p', 'p.id', '=', 'l.student_id')->where('l.school_id', $school)->where('p.school_id', $school)->where('l.parent_membership_id', $actor->membershipId)->where('l.student_id', $student)->whereNull('l.revoked_at')->where('p.active', true)->exists(), 404);
        $data = $this->aggregate($this->evidence($school, $from, $until)->where('e.student_id', $student));
        abort_if(count($data) > 1000, 422, 'بازه گزارش را کوچک‌تر انتخاب کنید.');

        return ['from' => $from, 'until_exclusive' => $until, 'skills' => $data];
    }
}
