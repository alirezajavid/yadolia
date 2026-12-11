<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Application\IdentityService;
use App\Shared\Auth\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InitialSchoolsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $password = config('yadolia.initial_manager_password');
            $hash = is_string($password) && $password !== '' ? Hash::make($password) : null;
            $plan = DB::table('subscription_plans')->where('key', 'trial-v1')->value('id');
            foreach ([
                ['ofogh', 'مدرسه افق', 'خانم پیرایش'],
                ['mehr', 'مدرسه مهر', 'خانم دیندار'],
                ['emam', 'مدرسه امام', 'آقای بغدادچی'],
            ] as [$slug, $name, $manager]) {
                if (DB::table('schools')->where('slug', $slug)->orWhere('name', $name)->exists()) {
                    if ($hash !== null) {
                        DB::table('users')->where('username', '123-'.$slug)->where('must_change_password', true)
                            ->whereNull('password')->update(['password' => $hash, 'updated_at' => now()]);
                    }

                    continue;
                }

                $school = (string) Str::ulid();
                DB::table('schools')->insert(['id' => $school, 'slug' => $slug, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                $membership = app(IdentityService::class)->createMembership($school, $manager, Role::Manager);
                $user = DB::table('memberships')->where('id', $membership)->value('user_id');
                DB::table('users')->where('id', $user)->update([
                    'username' => '123-'.$slug,
                    'password' => $hash,
                    'must_change_password' => true,
                    'updated_at' => now(),
                ]);
                DB::table('school_subscriptions')->insert([
                    'id' => (string) Str::ulid(), 'school_id' => $school, 'plan_id' => $plan,
                    'state' => 'trialing', 'starts_at' => now(), 'activated_by' => $user,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }
}
