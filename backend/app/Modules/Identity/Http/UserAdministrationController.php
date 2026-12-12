<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class UserAdministrationController
{
    private function admin(Request $request): IdentityContext
    {
        $actor = IdentityContext::from($request);
        $actor->allow(Role::Admin);

        return $actor;
    }

    public function index(Request $request): JsonResponse
    {
        $this->admin($request);
        $query = DB::table('users as u')->select('u.id', 'u.name', 'u.first_name', 'u.last_name', 'u.username', 'u.national_id', 'u.mobile', 'u.active', 'u.super_admin', 'u.manager_candidate');
        if ($request->query('role') === 'manager') {
            $query->where('u.active', true)->where(function ($q): void {
                $q->where('u.manager_candidate', true)->orWhereExists(function ($sub): void {
                    $sub->selectRaw('1')->from('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
                        ->whereColumn('m.user_id', 'u.id')->where('m.active', true)->where('r.role', 'manager');
                });
            });
        }
        $users = $query->orderBy('u.name')->orderBy('u.id')->paginate(50);
        $roles = DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
            ->join('schools as s', 's.id', '=', 'm.school_id')->whereIn('m.user_id', $users->pluck('id'))->where('m.active', true)
            ->select('m.user_id', 'm.school_id', 's.name as school_name', 'r.role')->get()->groupBy('user_id');
        $users->through(function ($user) use ($roles) {
            $user->roles = $roles->get($user->id, collect())->values();

            return $user;
        });

        return response()->json($users);
    }

    private function digits(string $value): string
    {
        return strtr(trim($value), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private function profile(Request $request, ?string $id = null): array
    {
        foreach (['national_id', 'mobile'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => $this->digits($request->input($field))]);
            }
        }
        if (is_string($request->input('username'))) {
            $request->merge(['username' => Str::lower(trim($request->input('username')))]);
        }
        $data = $request->validate([
            'first_name' => 'required|string|max:60',
            'last_name' => 'required|string|max:60',
            'username' => ['nullable', $id === null ? 'required' : 'present', 'string', 'regex:/^[a-z0-9_.-]{3,80}$/', Rule::unique('users', 'username')->ignore($id)],
            'national_id' => [$id === null && $request->boolean('manager_candidate') ? 'required' : 'nullable', 'string', 'regex:/^[0-9]{10}$/', Rule::unique('users', 'national_id')->ignore($id)],
            'mobile' => [$id === null && $request->boolean('manager_candidate') ? 'required' : 'nullable', 'string', 'regex:/^09[0-9]{9}$/'],
            'password' => [$id === null ? 'required' : 'nullable', 'string', 'min:12', 'max:72'],
            'super_admin' => 'required|boolean',
            'manager_candidate' => 'required|boolean',
            'active' => 'required|boolean',
        ]);
        if (! empty($data['national_id'])) {
            $code = $data['national_id'];
            $sum = 0;
            for ($i = 0; $i < 9; $i++) {
                $sum += (int) $code[$i] * (10 - $i);
            }
            $remainder = $sum % 11;
            abort_if(count(array_unique(str_split($code))) === 1 || (int) $code[9] !== ($remainder < 2 ? $remainder : 11 - $remainder), 422, 'کد ملی معتبر نیست.');
        }
        if (! empty($data['password'])) {
            abort_if(strlen($data['password']) > 72 || str_contains($data['password'], "\0"), 422, 'رمز عبور معتبر نیست.');
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        $data['name'] = trim($data['first_name'].' '.$data['last_name']);
        if (isset($data['password'])) {
            abort_if(empty($data['username']), 422, 'برای تعیین رمز عبور، نام کاربری لازم است.');
        }
        $data['updated_at'] = now();

        return $data;
    }

    private function guardAdministratorEligibility(?string $id, array $data): void
    {
        if (! ($data['super_admin'] ?? false)) {
            return;
        }
        abort_if(($data['manager_candidate'] ?? false) || ($id !== null && $this->assignedManager($id)), 422,
            'مدیر مدرسه نمی‌تواند ادمین سامانه باشد.');
    }

    private function audit(IdentityContext $actor, string $user, string $action, ?string $school = null): void
    {
        DB::table('audit_logs')->insert(['school_id' => $school, 'actor_id' => $actor->userId, 'entity_id' => $user, 'action' => $action, 'created_at' => now()]);
    }

    public function create(Request $request): JsonResponse
    {
        $actor = $this->admin($request);
        $data = $this->profile($request);
        $this->guardAdministratorEligibility(null, $data);
        $id = DB::transaction(function () use ($actor, $data): string {
            $this->lockAdministrators($actor);
            $id = (string) DB::table('users')->insertGetId([...$data, 'created_at' => now()]);
            $this->audit($actor, $id, 'admin.user.created');

            return $id;
        });

        return response()->json(['id' => $id], 201);
    }

    private function assignedManager(string $id): bool
    {
        return DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
            ->where('m.user_id', $id)->where('m.active', true)->where('r.role', 'manager')->exists();
    }

    private function lockAdministrators(IdentityContext $actor): void
    {
        $admins = DB::table('users')->where('super_admin', true)->where('active', true)->orderBy('id')->lockForUpdate()->pluck('id');
        abort_unless($admins->contains($actor->userId), 403);
    }

    private function protectLastAdministrator(object $user, array $data): void
    {
        $willRemainAdministrator = (bool) $user->active && (bool) $user->super_admin
            && (bool) ($data['active'] ?? $user->active) && (bool) ($data['super_admin'] ?? $user->super_admin);
        if ($willRemainAdministrator || ! $user->active || ! $user->super_admin) {
            return;
        }
        abort_if(DB::table('users')->where('active', true)->where('super_admin', true)->where('id', '!=', $user->id)->count() === 0,
            409, 'آخرین ادمین فعال سامانه را نمی‌توان غیرفعال کرد.');
    }

    public function update(Request $request): JsonResponse
    {
        $actor = $this->admin($request);
        $id = (string) $request->route('user');
        $data = $this->profile($request, $id);
        DB::transaction(function () use ($actor, $id, $data): void {
            $this->lockAdministrators($actor);
            $user = DB::table('users')->where('id', $id)->lockForUpdate()->first();
            abort_unless($user, 404);
            $this->guardAdministratorEligibility($id, $data);
            $this->protectLastAdministrator($user, $data);
            abort_if($id === (string) $actor->userId && (! $data['active'] || ! $data['super_admin'] || isset($data['password'])), 409, 'برای تغییر رمز خود از صفحه حساب استفاده کنید؛ نقش و وضعیت حساب خود را نمی‌توانید تغییر دهید.');
            abort_if($user->username !== null && empty($data['username']), 422, 'نام کاربری حساب فعال نمی‌تواند خالی باشد.');
            abort_if($data['super_admin'] && (empty($data['username']) || (! $user->password && ! isset($data['password']))), 422, 'برای ادمین نام کاربری و رمز عبور لازم است.');
            abort_if((! $data['active'] || ! $data['manager_candidate']) && $this->assignedManager($id), 409, 'ابتدا مدیر مدارس مرتبط را تغییر دهید.');
            DB::table('users')->where('id', $id)->update($data);
            $this->audit($actor, $id, 'admin.user.updated');
        });

        return response()->json(['message' => 'کاربر ذخیره شد.']);
    }

    public function disable(Request $request): JsonResponse
    {
        $actor = $this->admin($request);
        $id = (string) $request->route('user');
        abort_if($id === (string) $actor->userId, 409, 'حساب خود را نمی‌توانید حذف کنید.');
        DB::transaction(function () use ($actor, $id): void {
            $this->lockAdministrators($actor);
            $user = DB::table('users')->where('id', $id)->lockForUpdate()->first();
            abort_unless($user, 404);
            $this->protectLastAdministrator($user, ['active' => false]);
            abort_if($this->assignedManager($id), 409, 'ابتدا مدیر مدارس مرتبط را تغییر دهید.');
            DB::table('users')->where('id', $id)->update(['active' => false, 'updated_at' => now()]);
            $this->audit($actor, $id, 'admin.user.disabled');
        });

        return response()->json(['message' => 'حساب غیرفعال شد و سوابق آن حفظ شد.']);
    }

    public function addRole(Request $request): JsonResponse
    {
        $actor = $this->admin($request);
        $id = (string) $request->route('user');
        $data = $request->validate(['school_id' => 'required|integer|exists:schools,id', 'role' => 'required|in:teacher,parent,student']);
        $school = (string) $data['school_id'];
        DB::transaction(function () use ($actor, $id, $school, $data): void {
            abort_unless(DB::table('schools')->where('id', $school)->where('active', true)->lockForUpdate()->first(), 404);
            $user = DB::table('users')->where('id', $id)->where('active', true)->lockForUpdate()->first();
            abort_unless($user, 404);
            $membership = DB::table('memberships')->where('school_id', $school)->where('user_id', $id)->first();
            abort_if($membership && ! $membership->active, 409, 'عضویت مدرسه غیرفعال است.');
            $membershipId = $membership?->id ?? DB::table('memberships')->insertGetId(['school_id' => $school, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $key = ['school_id' => $school, 'membership_id' => $membershipId, 'role' => $data['role']];
            if (! DB::table('membership_roles')->where($key)->exists()) {
                DB::table('membership_roles')->insert($key);
                if ($data['role'] === 'student' && ! DB::table('student_profiles')->where('school_id', $school)->where('membership_id', $membershipId)->exists()) {
                    DB::table('student_profiles')->insert(['school_id' => $school, 'membership_id' => $membershipId, 'display_name' => $user->name]);
                }
                $this->audit($actor, $id, 'admin.user.role.added', $school);
            }
        });

        return response()->json(['message' => 'نقش اضافه شد.']);
    }

    public function removeRole(Request $request): JsonResponse
    {
        $actor = $this->admin($request);
        $id = (string) $request->route('user');
        $school = (string) $request->route('school');
        $role = (string) $request->route('schoolRole');
        abort_unless(in_array($role, ['teacher', 'parent', 'student'], true), 422, 'مدیر را از فرم مدرسه تغییر دهید.');
        DB::transaction(function () use ($actor, $id, $school, $role): void {
            abort_unless(DB::table('schools')->where('id', $school)->lockForUpdate()->first(), 404);
            $membership = DB::table('memberships')->where('school_id', $school)->where('user_id', $id)->first();
            abort_unless($membership, 404);
            $dependent = match ($role) {
                'teacher' => DB::table('teacher_assignments')->where('school_id', $school)->where('teacher_membership_id', $membership->id)->whereNull('ends_at')->exists(),
                'parent' => DB::table('parent_links')->where('school_id', $school)->where('parent_membership_id', $membership->id)->whereNull('revoked_at')->exists(),
                'student' => DB::table('student_profiles')->where('school_id', $school)->where('membership_id', $membership->id)->where(function ($q): void {
                    $q->whereExists(function ($sub): void {
                        $sub->selectRaw('1')->from('enrollments')->whereColumn('student_id', 'student_profiles.id')->whereNull('left_at');
                    })->orWhereExists(function ($sub): void {
                        $sub->selectRaw('1')->from('parent_links')->whereColumn('student_id', 'student_profiles.id')->whereNull('revoked_at');
                    });
                })->exists(),
                default => true,
            };
            abort_if($dependent, 409, 'ابتدا وابستگی‌های فعال این نقش را پایان دهید.');
            abort_unless(DB::table('membership_roles')->where(['school_id' => $school, 'membership_id' => $membership->id, 'role' => $role])->delete(), 404);
            if ($role === 'student') {
                $student = DB::table('student_profiles')->where('school_id', $school)->where('membership_id', $membership->id)->value('id');
                DB::table('student_access_grants')->where('school_id', $school)->where('student_id', $student)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            $this->audit($actor, $id, 'admin.user.role.removed', $school);
        });

        return response()->json(['message' => 'نقش حذف شد.']);
    }
}
