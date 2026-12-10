<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! DB::table('subscription_plans')->where('key', 'trial-v1')->exists()) {
            DB::table('subscription_plans')->insert(['id' => (string) Str::ulid(), 'key' => 'trial-v1', 'title' => 'آزمایشی', 'kind' => 'trial', 'max_classrooms' => 5, 'max_students_per_classroom' => 10, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (range(1, 12) as $level) {
            if (! DB::table('grades')->where('level', $level)->exists()) {
                DB::table('grades')->insert(['id' => (string) Str::ulid(), 'level' => $level, 'title' => 'پایه '.$level]);
            }
        }
    }
}
