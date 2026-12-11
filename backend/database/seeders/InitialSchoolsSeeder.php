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
                ['ofogh', 'مدرسه افق', 'خانم پیرایش', 'pirayesh'],
                ['mehr', 'مدرسه مهر', 'خانم دیندار', 'dindar'],
                ['emam', 'مدرسه امام', 'آقای بغدادچی', 'baghdadchi'],
            ] as [$slug, $name, $manager, $username]) {
                if (DB::table('schools')->where('slug', $slug)->orWhere('name', $name)->exists()) {
                    $members = DB::table('memberships as m')->join('schools as s', 's.id', '=', 'm.school_id')
                        ->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
                        ->where('s.slug', $slug)->where('r.role', 'manager')->pluck('m.user_id');
                    $legacy = DB::table('users')->whereIn('id', $members)->where('username', '123-'.$slug)->first();
                    if ($legacy) {
                        DB::table('users')->where('id', $legacy->id)->update(['username' => $username, 'updated_at' => now()]);
                    }
                    if ($hash !== null) {
                        DB::table('users')->whereIn('id', $members)->where('username', $username)->where('must_change_password', true)
                            ->whereNull('password')->update(['password' => $hash, 'updated_at' => now()]);
                    }

                    continue;
                }

                $school = (string) Str::ulid();
                DB::table('schools')->insert(['id' => $school, 'slug' => $slug, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                $membership = app(IdentityService::class)->createMembership($school, $manager, Role::Manager);
                $user = DB::table('memberships')->where('id', $membership)->value('user_id');
                DB::table('users')->where('id', $user)->update([
                    'username' => $username,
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
