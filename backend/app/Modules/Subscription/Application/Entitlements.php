<?php

declare(strict_types=1);

namespace App\Modules\Subscription\Application;

use Illuminate\Support\Facades\DB;

final class Entitlements
{
    // All quota-changing actions must hold this school row lock inside a transaction.
    public function lock(string $school): object
    {
        abort_unless(DB::table('schools')->where('id', $school)->where('active', true)->lockForUpdate()->first(), 403);
        $plan = DB::table('school_subscriptions as s')->join('subscription_plans as p', 'p.id', '=', 's.plan_id')
            ->where('s.school_id', $school)->whereNull('s.ended_at')->where('s.starts_at', '<=', now())
            ->whereIn('s.state', ['trialing', 'active'])->where(fn ($q) => $q->whereNull('s.ends_at')->orWhere('s.ends_at', '>', now()))
            ->select('p.*', 's.state', 's.ends_at')->first();
        abort_unless($plan, 403, 'اشتراک فعال نیست.');

        return $plan;
    }

    public function classroom(string $school, object $plan): void
    {
        $count = DB::table('classrooms')->where('school_id', $school)->where('state', 'active')->count();
        abort_if($plan->max_classrooms !== null && $count >= $plan->max_classrooms, 409, 'ظرفیت کلاس‌های مدرسه تکمیل شده است.');
    }

    public function student(string $school, string $classroom, object $plan): void
    {
        $count = DB::table('enrollments')->where('school_id', $school)->where('classroom_id', $classroom)->whereNull('left_at')->distinct()->count('student_id');
        abort_if($plan->max_students_per_classroom !== null && $count >= $plan->max_students_per_classroom, 409, 'ظرفیت دانش‌آموزان کلاس تکمیل شده است.');
    }
}
