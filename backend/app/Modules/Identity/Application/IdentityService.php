<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class IdentityService
{
    public function managerSchools(string $userId)
    {
        return DB::table('memberships as m')->join('membership_roles as r', function ($join): void {
            $join->on('r.school_id', '=', 'm.school_id')->on('r.membership_id', '=', 'm.id');
        })->join('schools as s', 's.id', '=', 'm.school_id')
            ->where('m.user_id', $userId)->where('m.active', true)->where('s.active', true)->where('r.role', Role::Manager->value)
            ->select('s.id', 's.name')->distinct()->orderBy('s.name')->orderBy('s.id');
    }

    public function resolve(array $session): ?IdentityContext
    {
        $role = Role::tryFrom($session['role'] ?? '');
        if (! $role || ! isset($session['user_id'])) {
            return null;
        }
        $user = DB::table('users')->where('id', $session['user_id'])->where('active', true)->first();
        if (! $user) {
            return null;
        }
        if ($role === Role::Manager && (! is_string($session['credential'] ?? null) || ! hash_equals(hash('sha256', (string) $user->password), $session['credential']))) {
            return null;
        }
        if ($role === Role::Manager && ($session['school_selection_pending'] ?? false) === true && ($session['school_id'] ?? null) === null) {
            return $this->managerSchools($user->id)->exists() ? new IdentityContext($user->id, $role, null, null) : null;
        }
        if ($role === Role::Admin) {
            $isSchoolManager = $this->managerSchools($user->id)->exists();

            return $user->super_admin && ! $isSchoolManager && is_string($session['credential'] ?? null) && hash_equals(hash('sha256', (string) $user->password), $session['credential']) ? new IdentityContext($user->id, $role, null, null) : null;
        }
        $membership = DB::table('memberships as m')->join('membership_roles as r', function ($join) {
            $join->on('r.school_id', '=', 'm.school_id')->on('r.membership_id', '=', 'm.id');
        })->join('schools as s', 's.id', '=', 'm.school_id')
            ->where('m.user_id', $user->id)->where('m.school_id', $session['school_id'] ?? null)
            ->where('m.active', true)->where('s.active', true)->where('r.role', $role->value)
            ->select('m.id', 'm.school_id', 's.student_auth_mode', 's.student_auth_epoch')->first();
        if (! $membership) {
            return null;
        }
        if ($role === Role::Student) {
            $student = DB::table('student_profiles')->where('school_id', $membership->school_id)->where('membership_id', $membership->id)->where('active', true)->first();
            if (! $student) {
                return null;
            }
            if (($session['epoch'] ?? null) !== (int) $membership->student_auth_epoch) {
                return null;
            }
            if (($session['method'] ?? null) === 'link') {
                if ($membership->student_auth_mode === 'password_only') {
                    return null;
                }
                if (! DB::table('student_access_grants')->where('id', $session['grant_id'] ?? null)->where('school_id', $membership->school_id)
                    ->where('student_id', $student->id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists()) {
                    return null;
                }
            } elseif (($session['method'] ?? null) !== 'password' || $membership->student_auth_mode === 'link_only') {
                return null;
            }
        }

        return new IdentityContext($user->id, $role, $membership->school_id, $membership->id);
    }

    public function passwordSession(Role $role, string $username, string $password, ?string $school, bool $chooseSchool = false): array
    {
        abort_if(strlen($password) > 72 || str_contains($password, "\0"), 401, 'نام کاربری یا رمز عبور معتبر نیست.');
        if ($role === Role::Manager && $school !== null) {
            $selected = DB::table('schools')->where(ctype_digit($school) ? 'id' : 'slug', $school)->first();
            abort_unless($selected, 401, 'نام کاربری یا رمز عبور معتبر نیست.');
            $school = $selected->id;
        }
        $user = DB::table('users')->where('username', Str::lower($username))->first();
        $hash = $user?->password ?? '$2y$12$4T5.d84nQM8hZfN3k2R3kOe7HbHnFbOkeuPH/pmj0zpd9kZEIUS4C';
        $valid = Hash::check($password, $hash);
        abort_unless($user && $user->password && $valid, 401, 'نام کاربری یا رمز عبور معتبر نیست.');
        if ($role === Role::Manager && $school === null && $chooseSchool) {
            $session = ['user_id' => $user->id, 'role' => $role->value, 'school_id' => null, 'method' => 'password',
                'credential' => hash('sha256', $user->password), 'school_selection_pending' => true];
            abort_unless($this->resolve($session), 401, 'نام کاربری یا رمز عبور معتبر نیست.');

            return $session;
        }
        if ($role !== Role::Admin && $school === null) {
            $schools = DB::table('memberships as m')->join('membership_roles as r', function ($join) {
                $join->on('r.school_id', '=', 'm.school_id')->on('r.membership_id', '=', 'm.id');
            })->join('schools as s', 's.id', '=', 'm.school_id')->where('m.user_id', $user->id)
                ->where('m.active', true)->where('s.active', true)->where('r.role', $role->value)
                ->distinct()->limit(2)->pluck('m.school_id');
            abort_unless($schools->count() === 1, 401, 'نام کاربری یا رمز عبور معتبر نیست.');
            $school = $schools->first();
        }
        $session = ['user_id' => $user->id, 'role' => $role->value, 'school_id' => $role === Role::Admin ? null : $school, 'method' => 'password'];
        if (in_array($role, [Role::Admin, Role::Manager], true)) {
            $session['credential'] = hash('sha256', $user->password);
        }
        if ($role === Role::Student) {
            $session['epoch'] = (int) DB::table('schools')->where('id', $school)->value('student_auth_epoch');
        }
        abort_unless($this->resolve($session), 401, 'نام کاربری یا رمز عبور معتبر نیست.');

        return $session;
    }

    public function linkSession(string $token): array
    {
        $grant = DB::table('student_access_grants as g')->join('student_profiles as p', function ($j) {
            $j->on('p.school_id', '=', 'g.school_id')->on('p.id', '=', 'g.student_id');
        })->join('memberships as m', 'm.id', '=', 'p.membership_id')->join('schools as s', 's.id', '=', 'g.school_id')
            ->where('g.token_hash', hash('sha256', $token))->whereNull('g.revoked_at')->where('g.expires_at', '>', now())
            ->select('g.id', 'g.school_id', 'm.user_id', 's.student_auth_epoch')->first();
        abort_unless($grant, 401, 'لینک ورود معتبر نیست.');
        $session = ['user_id' => $grant->user_id, 'role' => 'student', 'school_id' => $grant->school_id, 'method' => 'link', 'grant_id' => $grant->id, 'epoch' => (int) $grant->student_auth_epoch];
        abort_unless($this->resolve($session), 401, 'لینک ورود معتبر نیست.');

        return $session;
    }

    public function createMembership(string $school, string $name, Role $role): string
    {
        $user = (string) DB::table('users')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $membership = (string) DB::table('memberships')->insertGetId(['school_id' => $school, 'user_id' => $user, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('membership_roles')->insert(['school_id' => $school, 'membership_id' => $membership, 'role' => $role->value]);

        return $membership;
    }

    public function invite(string $school, string $membership, Role $role): string
    {
        $token = bin2hex(random_bytes(32));
        DB::table('account_invitations')->where('school_id', $school)->where('membership_id', $membership)->whereNull('redeemed_at')->update(['redeemed_at' => now()]);
        DB::table('account_invitations')->insert(['school_id' => $school, 'membership_id' => $membership, 'role' => $role->value, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);

        return $token;
    }

    public function redeem(Role $role, string $token, string $username, string $password): void
    {
        DB::transaction(function () use ($role, $token, $username, $password) {
            $inv = DB::table('account_invitations')->where('token_hash', hash('sha256', $token))->where('role', $role->value)->whereNull('redeemed_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($inv, 401, 'دعوت معتبر نیست.');
            $membership = DB::table('memberships')->where('school_id', $inv->school_id)->where('id', $inv->membership_id)->where('active', true)->first();
            abort_unless($membership && DB::table('schools')->where('id', $inv->school_id)->where('active', true)->exists()
                && DB::table('membership_roles')->where('school_id', $inv->school_id)->where('membership_id', $membership->id)->where('role', $role->value)->exists(), 401);
            $user = DB::table('users')->where('id', $membership->user_id)->where('active', true)->lockForUpdate()->first();
            abort_unless($user && ! $user->password && ! $user->username, 409, 'حساب قبلاً فعال شده است.');
            $canonical = Str::lower($username);
            abort_if(DB::table('users')->where('username', $canonical)->exists(), 422, 'نام کاربری قابل استفاده نیست.');
            DB::table('users')->where('id', $user->id)->update(['username' => $canonical, 'password' => Hash::make($password), 'updated_at' => now()]);
            DB::table('account_invitations')->where('id', $inv->id)->update(['redeemed_at' => now()]);
        });
    }
}
