<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    config(['session.driver' => 'database', 'session.secure' => true]);
    foreach (['admin', 'manager', 'teacher', 'student', 'parent', 'public'] as $role) {
        config(['yadolia.origins.'.$role => 'https://'.$role.'.example.test']);
    }
    DB::table('users')->insert(['id' => (string) Str::ulid(), 'username' => 'root-test', 'name' => 'Admin Test', 'password' => Hash::make('Testing123456'), 'super_admin' => true, 'created_at' => now(), 'updated_at' => now()]);
});

// Exercise real encrypted role cookies and CSRF tokens, not actingAs shortcuts.
function api($test, string $role, string $method, string $path, array $data = [], ?array &$client = null): TestResponse
{
    $headers = ['Origin' => 'https://'.$role.'.example.test', 'Accept' => 'application/json'];
    if (isset($client['csrf'])) {
        $headers['X-CSRF-TOKEN'] = $client['csrf'];
    }
    $cookies = isset($client['cookie']) ? ['yadolia_'.$role.'_session' => $client['cookie']] : [];
    $res = $test->call($method, '/api/v1/'.$role.'/'.$path, [], $cookies, [], [
        'HTTP_ORIGIN' => $headers['Origin'], 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
        'HTTP_X_CSRF_TOKEN' => $headers['X-CSRF-TOKEN'] ?? '',
    ], json_encode($data));
    foreach ($res->headers->getCookies() as $cookie) {
        if ($cookie->getName() === 'yadolia_'.$role.'_session') {
            expect($cookie->isHttpOnly())->toBeTrue();
            expect($cookie->isSecure())->toBeTrue();
            expect($cookie->getDomain())->toBeNull();
            $client['cookie'] = $cookie->getValue();
        }
    }
    if (is_array($res->json()) && $res->json('csrf_token')) {
        $client['csrf'] = $res->json('csrf_token');
    }

    return $res;
}
function login($test, string $role, string $username, ?string $school = null): array
{
    $client = [];
    api($test, $role, 'GET', 'csrf', [], $client)->assertOk();
    api($test, $role, 'POST', 'login', ['username' => $username, 'password' => 'Testing123456', 'school_id' => $school], $client)->assertOk();

    return $client;
}
function activateAccount($test, string $role, string $token, string $username): void
{
    $client = [];
    api($test, $role, 'GET', 'csrf', [], $client)->assertOk();
    api($test, $role, 'POST', 'redeem-invitation', ['token' => $token, 'username' => $username, 'password' => 'Testing123456', 'password_confirmation' => 'Testing123456'], $client)->assertOk();
}
function createSchool($test, array &$admin, string $slug): array
{
    $school = api($test, 'admin', 'POST', 'schools', ['name' => 'School '.$slug, 'slug' => $slug, 'manager_name' => 'Manager '.$slug], $admin)->assertCreated()->json();
    activateAccount($test, 'manager', $school['invitation_token'], 'manager-'.$slug);
    $manager = login($test, 'manager', 'manager-'.$slug, $school['id']);
    $year = api($test, 'manager', 'POST', 'academic-years', ['title' => '1405', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30'], $manager)->assertCreated()->json('id');
    $grade = DB::table('grades')->where('level', 4)->value('id');

    return [$school['id'], $manager, $year, $grade];
}

it('requires correct origin, CSRF, role and membership', function (): void {
    $this->getJson('/api/v1/health')->assertOk();
    $this->getJson('/api/v1/admin/csrf')->assertForbidden();
    $this->withHeader('Origin', 'https://teacher.example.test')->getJson('/api/v1/admin/csrf')->assertForbidden();
    $client = [];
    api($this, 'admin', 'GET', 'csrf', [], $client)->assertOk();
    $wrong = ['cookie' => $client['cookie'], 'csrf' => 'wrong'];
    api($this, 'admin', 'POST', 'login', ['username' => 'root-test', 'password' => 'Testing123456'], $wrong)->assertStatus(419);
    api($this, 'admin', 'POST', 'login', ['username' => 'ROOT-TEST', 'password' => 'Testing123456'], $client)->assertOk();
    api($this, 'admin', 'GET', 'me', [], $client)->assertOk()->assertJsonPath('role', 'admin');
    $copied = $client;
    api($this, 'teacher', 'GET', 'me', [], $copied)->assertUnauthorized();
    api($this, 'admin', 'POST', 'logout', [], $client)->assertOk();
    api($this, 'admin', 'GET', 'me', [], $client)->assertUnauthorized();
});

it('isolates schools, enforces trial caps and supports many teachers and subjects', function (): void {
    $admin = login($this, 'admin', 'root-test');
    [$school,$manager,$year,$grade] = createSchool($this, $admin, 'alpha');
    [$other,$otherManager,$otherYear] = createSchool($this, $admin, 'beta');
    $classIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $classIds[] = api($this, 'manager', 'POST', 'classrooms', ['name' => 'Class '.$i, 'academic_year_id' => $year, 'grade_id' => $grade], $manager)->assertCreated()->json('id');
    }
    api($this, 'manager', 'POST', 'classrooms', ['name' => 'Class 6', 'academic_year_id' => $year, 'grade_id' => $grade], $manager)->assertStatus(409);
    api($this, 'manager', 'POST', 'classrooms', ['name' => 'Foreign', 'academic_year_id' => $year, 'grade_id' => $grade], $otherManager)->assertNotFound();
    api($this, 'manager', 'GET', 'classrooms/'.$classIds[0].'/students', [], $otherManager)->assertNotFound();
    for ($i = 1; $i <= 10; $i++) {
        api($this, 'manager', 'POST', 'classrooms/'.$classIds[0].'/students', ['display_name' => 'Student '.$i], $manager)->assertCreated();
    }
    api($this, 'manager', 'POST', 'classrooms/'.$classIds[0].'/students', ['display_name' => 'Student 11'], $manager)->assertStatus(409);
    $subjectA = api($this, 'admin', 'POST', 'grades/'.$grade.'/subjects', ['title' => 'Math'], $admin)->assertCreated()->json('id');
    $subjectB = api($this, 'admin', 'POST', 'grades/'.$grade.'/subjects', ['title' => 'Science'], $admin)->assertCreated()->json('id');
    $staff = api($this, 'manager', 'POST', 'staff', ['name' => 'Teacher One', 'role' => 'teacher'], $manager)->assertCreated()->json();
    activateAccount($this, 'teacher', $staff['invitation_token'], 'teacher-one');
    $teacher = login($this, 'teacher', 'teacher-one', $school);
    api($this, 'teacher', 'GET', 'classrooms/'.$classIds[0].'/students', [], $teacher)->assertNotFound();
    foreach ([[$classIds[0], $subjectA], [$classIds[0], $subjectB], [$classIds[1], $subjectA]] as [$class,$subject]) {
        api($this, 'manager', 'POST', 'classrooms/'.$class.'/teacher-assignments', ['teacher_membership_id' => $staff['id'], 'subject_id' => $subject], $manager)->assertCreated();
    }
    api($this, 'teacher', 'GET', 'classrooms', [], $teacher)->assertOk()->assertJsonPath('total', 2);
    api($this, 'teacher', 'GET', 'classrooms/'.$classIds[0].'/students', [], $teacher)->assertOk()->assertJsonPath('total', 10);
    api($this, 'teacher', 'GET', 'schools', [], $teacher)->assertForbidden();
    $paid = api($this, 'admin', 'POST', 'plans', ['key' => 'paid-v1', 'title' => 'Paid', 'max_classrooms' => null, 'max_students_per_classroom' => 15], $admin)->assertCreated()->json('id');
    api($this, 'admin', 'POST', 'schools/'.$school.'/subscription', ['plan_id' => $paid], $admin)->assertOk();
    api($this, 'manager', 'POST', 'classrooms', ['name' => 'Class 6', 'academic_year_id' => $year, 'grade_id' => $grade], $manager)->assertCreated();
    api($this, 'manager', 'POST', 'classrooms/'.$classIds[0].'/students', ['display_name' => 'Student 11'], $manager)->assertCreated();
    expect(DB::table('school_subscriptions')->where('school_id', $school)->count())->toBe(2);
});

it('rotates and revokes links and enforces three student login modes', function (): void {
    $admin = login($this, 'admin', 'root-test');
    [$school,$manager,$year,$grade] = createSchool($this, $admin, 'mode');
    $class = api($this, 'manager', 'POST', 'classrooms', ['name' => 'A', 'academic_year_id' => $year, 'grade_id' => $grade], $manager)->assertCreated()->json('id');
    $student = api($this, 'manager', 'POST', 'classrooms/'.$class.'/students', ['display_name' => 'Student'], $manager)->assertCreated()->json();
    $linkPath = 'classrooms/'.$class.'/students/'.$student['id'].'/access-link';
    $token = api($this, 'manager', 'POST', $linkPath, [], $manager)->assertCreated()->json('token');
    expect(DB::table('student_access_grants')->value('token_hash'))->toBe(hash('sha256', $token));
    $client = [];
    api($this, 'student', 'GET', 'csrf', [], $client)->assertOk();
    api($this, 'student', 'POST', 'exchange', ['token' => $token], $client)->assertOk();
    api($this, 'student', 'GET', 'me', [], $client)->assertOk();
    api($this, 'manager', 'PATCH', 'school/student-auth-mode', ['mode' => 'password_only'], $manager)->assertStatus(409);
    activateAccount($this, 'student', $student['invitation_token'], 'student-one');
    $passwordClient = [];
    api($this, 'student', 'GET', 'csrf', [], $passwordClient)->assertOk();
    api($this, 'student', 'POST', 'login', ['username' => 'student-one', 'password' => 'Testing123456', 'school_id' => $school], $passwordClient)->assertUnauthorized();
    api($this, 'manager', 'PATCH', 'school/student-auth-mode', ['mode' => 'both'], $manager)->assertOk();
    $passwordClient = login($this, 'student', 'student-one', $school);
    api($this, 'student', 'GET', 'me', [], $passwordClient)->assertOk();
    $client = [];
    api($this, 'student', 'GET', 'csrf', [], $client)->assertOk();
    api($this, 'student', 'POST', 'exchange', ['token' => $token], $client)->assertOk();
    api($this, 'manager', 'DELETE', $linkPath, [], $manager)->assertOk();
    api($this, 'student', 'GET', 'me', [], $client)->assertUnauthorized();
    $token2 = api($this, 'manager', 'POST', $linkPath, [], $manager)->assertCreated()->json('token');
    api($this, 'manager', 'PATCH', 'school/student-auth-mode', ['mode' => 'password_only'], $manager)->assertOk();
    api($this, 'student', 'GET', 'me', [], $passwordClient)->assertUnauthorized();
    $client = [];
    api($this, 'student', 'GET', 'csrf', [], $client)->assertOk();
    api($this, 'student', 'POST', 'exchange', ['token' => $token2], $client)->assertUnauthorized();
});

it('protects parent links, public requests and historical classroom records', function (): void {
    $admin = login($this, 'admin', 'root-test');
    [$school,$manager,$year,$grade] = createSchool($this, $admin, 'parent');
    [$other,$otherManager,$otherYear] = createSchool($this, $admin, 'foreign');
    $class = api($this, 'manager', 'POST', 'classrooms', ['name' => 'A', 'academic_year_id' => $year, 'grade_id' => $grade], $manager)->assertCreated()->json('id');
    $student = api($this, 'manager', 'POST', 'classrooms/'.$class.'/students', ['display_name' => 'Student'], $manager)->assertCreated()->json('id');
    $parent = api($this, 'manager', 'POST', 'staff', ['name' => 'Parent', 'role' => 'parent'], $manager)->assertCreated()->json();
    activateAccount($this, 'parent', $parent['invitation_token'], 'parent-one');
    $parentClient = login($this, 'parent', 'parent-one', $school);
    api($this, 'parent', 'GET', 'children', [], $parentClient)->assertOk()->assertJsonPath('total', 0);
    $link = 'parents/'.$parent['id'].'/children/'.$student;
    api($this, 'manager', 'POST', $link, ['consent_verified' => true], $otherManager)->assertNotFound();
    api($this, 'manager', 'POST', $link, ['consent_verified' => false], $manager)->assertUnprocessable();
    api($this, 'manager', 'POST', $link, ['consent_verified' => true], $manager)->assertCreated();
    api($this, 'parent', 'GET', 'children', [], $parentClient)->assertOk()->assertJsonPath('data.0.id', $student);
    api($this, 'manager', 'DELETE', $link, [], $manager)->assertOk();
    api($this, 'parent', 'GET', 'children', [], $parentClient)->assertOk()->assertJsonPath('total', 0);
    api($this, 'manager', 'POST', 'classrooms/'.$class.'/archive', [], $manager)->assertOk();
    api($this, 'manager', 'POST', 'classrooms/'.$class.'/students', ['display_name' => 'Other'], $manager)->assertStatus(409);
    expect(DB::table('enrollments')->where('student_id', $student)->exists())->toBeTrue();
    $lead = ['school_name' => 'New school', 'contact_name' => 'Applicant', 'contact_phone' => '0000000000', 'consent' => true, 'consent_version' => 'v1'];
    $this->postJson('/api/v1/public/school-requests', $lead, ['Origin' => 'https://teacher.example.test'])->assertForbidden();
    $this->postJson('/api/v1/public/school-requests', $lead, ['Origin' => 'https://public.example.test'])->assertCreated();
    api($this, 'admin', 'GET', 'school-requests', [], $admin)->assertOk()->assertJsonPath('total', 1);
    api($this, 'manager', 'GET', 'school-requests', [], $manager)->assertForbidden();
});

it('publishes curriculum and immutable question versions with school and role isolation', function (): void {
    $admin = login($this, 'admin', 'root-test');
    [$school,$manager] = createSchool($this, $admin, 'catalog');
    [$other,$otherManager] = createSchool($this, $admin, 'catalog-other');
    $system = api($this, 'admin', 'POST', 'education-systems', ['code' => 'ir', 'title' => 'Iran', 'locale' => 'fa'], $admin)->assertCreated()->json('id');
    $version = api($this, 'admin', 'POST', 'education-systems/'.$system.'/versions', ['title' => '1405'], $admin)->assertCreated()->json('id');
    $skill = api($this, 'admin', 'POST', 'education-systems/'.$system.'/skills', ['stable_code' => 'math.mul.7.8', 'title' => 'Multiplication'], $admin)->assertCreated()->json('id');
    $path = 'curriculum-versions/'.$version.'/nodes';
    api($this, 'manager', 'GET', $path, [], $manager)->assertNotFound();
    api($this, 'admin', 'POST', $path, ['title' => 'Wrong', 'kind' => 'topic'], $admin)->assertUnprocessable();
    $parent = null;
    foreach (['grade', 'subject', 'chapter', 'topic', 'skill'] as $kind) {
        $data = ['kind' => $kind, 'title' => $kind, 'parent_id' => $parent];
        if ($kind === 'skill') {
            $data['skill_version_id'] = $skill;
        }
        $parent = api($this, 'admin', 'POST', $path, $data, $admin)->assertCreated()->json('id');
    }
    api($this, 'admin', 'POST', 'curriculum-versions/'.$version.'/publish', [], $admin)->assertOk();
    api($this, 'admin', 'POST', $path, ['title' => 'Too late', 'kind' => 'grade'], $admin)->assertStatus(409);
    api($this, 'manager', 'GET', $path, [], $manager)->assertOk()->assertJsonPath('total', 5);
    $staff = api($this, 'manager', 'POST', 'staff', ['name' => 'Teacher One', 'role' => 'teacher'], $manager)->assertCreated()->json();
    activateAccount($this, 'teacher', $staff['invitation_token'], 'catalog-t1');
    $teacher = login($this, 'teacher', 'catalog-t1', $school);
    $staff2 = api($this, 'manager', 'POST', 'staff', ['name' => 'Teacher Two', 'role' => 'teacher'], $manager)->assertCreated()->json();
    activateAccount($this, 'teacher', $staff2['invitation_token'], 'catalog-t2');
    $same = login($this, 'teacher', 'catalog-t2', $school);
    $staff3 = api($this, 'manager', 'POST', 'staff', ['name' => 'Teacher Three', 'role' => 'teacher'], $otherManager)->assertCreated()->json();
    activateAccount($this, 'teacher', $staff3['invitation_token'], 'catalog-t3');
    $foreign = login($this, 'teacher', 'catalog-t3', $other);
    $data = ['scope' => 'school', 'kind' => 'multiple_choice', 'prompt' => ['text' => '7 × 8?', 'options' => [['id' => 'a', 'text' => '56'], ['id' => 'b', 'text' => '54']]], 'answer_spec' => ['optionIds' => ['a']], 'difficulty' => 3, 'skills' => [['skill_version_id' => $skill, 'weight_bp' => 10000]]];
    $invalid = $data;
    $invalid['skills'][0]['weight_bp'] = 9000;
    api($this, 'teacher', 'POST', 'questions', $invalid, $teacher)->assertUnprocessable();
    $invalid = $data;
    $invalid['answer_spec'] = ['optionIds' => ['wrong']];
    api($this, 'teacher', 'POST', 'questions', $invalid, $teacher)->assertUnprocessable();
    $question = api($this, 'teacher', 'POST', 'questions', $data, $teacher)->assertCreated()->json();
    $qpath = 'questions/'.$question['id'].'/versions/'.$question['version_id'];
    api($this, 'teacher', 'GET', $qpath, [], $same)->assertNotFound();
    api($this, 'teacher', 'POST', $qpath.'/publish', [], $teacher)->assertOk();
    api($this, 'teacher', 'GET', $qpath, [], $same)->assertOk()->assertJsonPath('answer_spec.optionIds.0', 'a');
    api($this, 'teacher', 'GET', $qpath, [], $foreign)->assertNotFound();
    api($this, 'manager', 'GET', $qpath, [], $manager)->assertForbidden();
    $revision = $data;
    $revision['prompt']['text'] = 'New wording';
    $new = api($this, 'teacher', 'POST', 'questions/'.$question['id'].'/versions', $revision, $teacher)->assertCreated()->json('id');
    api($this, 'teacher', 'GET', $qpath, [], $teacher)->assertOk()->assertJsonPath('prompt.text', '7 × 8?');
    api($this, 'teacher', 'GET', 'questions/'.$question['id'].'/versions/'.$new, [], $same)->assertNotFound();
    api($this, 'teacher', 'GET', 'questions/'.$question['id'].'/versions', [], $same)->assertOk()->assertJsonPath('total', 1);
    api($this, 'teacher', 'POST', 'questions/'.$question['id'].'/versions', $revision, $same)->assertNotFound();
});
