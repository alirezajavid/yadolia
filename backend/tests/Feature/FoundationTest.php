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
    DB::table('users')->insert(['username' => 'root-test', 'name' => 'Admin Test', 'password' => Hash::make('Testing123456'), 'super_admin' => true, 'created_at' => now(), 'updated_at' => now()]);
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
    $teacher = login($this, 'teacher', 'teacher-one');
    api($this, 'teacher', 'GET', 'classrooms/'.$classIds[0].'/students', [], $teacher)->assertNotFound();
    foreach ([[$classIds[0], $subjectA], [$classIds[0], $subjectB], [$classIds[1], $subjectA]] as [$class,$subject]) {
        api($this, 'manager', 'POST', 'classrooms/'.$class.'/teacher-assignments', ['teacher_membership_id' => $staff['id'], 'subject_id' => $subject], $manager)->assertCreated();
    }
    $path = 'classrooms/'.$classIds[0].'/teacher-assignments';
    api($this, 'manager', 'GET', $path, [], $manager)->assertOk()->assertJsonPath('total', 2);
    api($this, 'manager', 'GET', $path, [], $otherManager)->assertNotFound();
    api($this, 'teacher', 'GET', $path, [], $teacher)->assertForbidden();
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
    $grant = api($this, 'manager', 'POST', $linkPath, [], $manager)->assertCreated()->json();
    expect($grant['url'])->toBe(config('yadolia.origins.student').'/#/login?token='.$grant['token']);
    $token = $grant['token'];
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
    api($this, 'parent', 'GET', 'children/'.$student.'/skill-report', [], $parentClient)->assertNotFound();
    $link = 'parents/'.$parent['id'].'/children/'.$student;
    api($this, 'manager', 'POST', $link, ['consent_verified' => true], $otherManager)->assertNotFound();
    api($this, 'manager', 'POST', $link, ['consent_verified' => false], $manager)->assertUnprocessable();
    api($this, 'manager', 'POST', $link, ['consent_verified' => true], $manager)->assertCreated();
    api($this, 'parent', 'GET', 'children', [], $parentClient)->assertOk()->assertJsonPath('data.0.id', $student);
    api($this, 'parent', 'GET', 'children/'.$student.'/skill-report', [], $parentClient)->assertOk()->assertJsonPath('skills', []);
    api($this, 'manager', 'DELETE', $link, [], $manager)->assertOk();
    api($this, 'parent', 'GET', 'children', [], $parentClient)->assertOk()->assertJsonPath('total', 0);
    api($this, 'parent', 'GET', 'children/'.$student.'/skill-report', [], $parentClient)->assertNotFound();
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
    $catalogSubject = DB::table('subjects')->where('grade_id', DB::table('grades')->where('level', 7)->value('id'))->first();
    $system = api($this, 'admin', 'POST', 'education-systems', ['code' => 'ir-test', 'title' => 'Iran test', 'locale' => 'fa'], $admin)->assertCreated()->json('id');
    $version = api($this, 'admin', 'POST', 'education-systems/'.$system.'/versions', ['title' => '1405'], $admin)->assertCreated()->json('id');
    $skill = api($this, 'admin', 'POST', 'education-systems/'.$system.'/skills', ['stable_code' => 'math.mul.7.8', 'subject_id' => $catalogSubject->id, 'title' => 'Multiplication'], $admin)->assertCreated()->json('id');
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
    $data = ['scope' => 'school', 'kind' => 'multiple_choice', 'subject_id' => $catalogSubject->id, 'prompt' => ['text' => '7 × 8?', 'options' => [['id' => 'a', 'text' => '56'], ['id' => 'b', 'text' => '54']]], 'answer_spec' => ['optionIds' => ['a']], 'difficulty' => 3, 'skills' => [['skill_version_id' => $skill, 'weight_bp' => 10000]]];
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
    $seededGlobalVersions = DB::table('question_versions as qv')
        ->join('questions as q', 'q.id', '=', 'qv.question_id')
        ->where('q.scope', 'global')
        ->whereNotNull('qv.published_at')
        ->count();
    api($this, 'teacher', 'GET', 'question-versions', [], $teacher)->assertOk()->assertJsonPath('total', $seededGlobalVersions + 2);
    api($this, 'teacher', 'GET', 'question-versions?per_page=1&page=2', [], $teacher)->assertOk()->assertJsonPath('per_page', 1);
    api($this, 'teacher', 'GET', 'question-versions', [], $same)->assertOk()->assertJsonPath('total', $seededGlobalVersions + 1)->assertJsonFragment(['title' => '7 × 8?'])->assertJsonMissingPath('data.0.answer_spec');
    api($this, 'teacher', 'GET', 'question-versions', [], $foreign)->assertOk()->assertJsonPath('total', $seededGlobalVersions)->assertJsonMissing(['title' => '7 × 8?']);
    api($this, 'manager', 'GET', 'question-versions', [], $manager)->assertForbidden();
    api($this, 'teacher', 'POST', 'questions/'.$question['id'].'/versions', $revision, $same)->assertNotFound();
});

it('runs a versioned assigned game securely through multiple assessments and reports', function (): void {
    $admin = login($this, 'admin', 'root-test');
    [$school,$manager,$year,$grade] = createSchool($this, $admin, 'runtime');
    [$other,$foreignManager] = createSchool($this, $admin, 'runtime-other');
    $class = api($this, 'manager', 'POST', 'classrooms', ['name' => 'A', 'academic_year_id' => $year, 'grade_id' => $grade], $manager)->assertCreated()->json('id');
    $subject = api($this, 'admin', 'POST', 'grades/'.$grade.'/subjects', ['title' => 'Math'], $admin)->assertCreated()->json('id');
    $otherSubject = api($this, 'admin', 'POST', 'grades/'.$grade.'/subjects', ['title' => 'Science'], $admin)->assertCreated()->json('id');
    $staff = api($this, 'manager', 'POST', 'staff', ['name' => 'Teacher', 'role' => 'teacher'], $manager)->assertCreated()->json();
    activateAccount($this, 'teacher', $staff['invitation_token'], 'runtime-teacher');
    $teacher = login($this, 'teacher', 'runtime-teacher', $school);
    api($this, 'manager', 'POST', 'classrooms/'.$class.'/teacher-assignments', ['teacher_membership_id' => $staff['id'], 'subject_id' => $subject], $manager)->assertCreated();
    $student = api($this, 'manager', 'POST', 'classrooms/'.$class.'/students', ['display_name' => 'Student'], $manager)->assertCreated()->json('id');
    $student2 = api($this, 'manager', 'POST', 'classrooms/'.$class.'/students', ['display_name' => 'Another student'], $manager)->assertCreated()->json('id');
    $clients = [];
    foreach ([$student, $student2] as $i => $studentId) {
        $token = api($this, 'manager', 'POST', 'classrooms/'.$class.'/students/'.$studentId.'/access-link', [], $manager)->assertCreated()->json('token');
        $clients[$i] = [];
        api($this, 'student', 'GET', 'csrf', [], $clients[$i])->assertOk();
        api($this, 'student', 'POST', 'exchange', ['token' => $token], $clients[$i])->assertOk();
    }
    $system = api($this, 'admin', 'POST', 'education-systems', ['code' => 'ir-runtime', 'title' => 'Iran', 'locale' => 'fa'], $admin)->assertCreated()->json('id');
    $curriculum = api($this, 'admin', 'POST', 'education-systems/'.$system.'/versions', ['title' => '1405'], $admin)->assertCreated()->json('id');
    $skill = api($this, 'admin', 'POST', 'education-systems/'.$system.'/skills', ['stable_code' => 'math.7.8', 'subject_id' => $subject, 'title' => 'Multiplication'], $admin)->assertCreated()->json('id');
    $parent = null;
    foreach (['grade', 'subject', 'chapter', 'topic', 'skill'] as $kind) {
        $data = ['kind' => $kind, 'title' => $kind, 'parent_id' => $parent];
        if ($kind === 'skill') {
            $data['skill_version_id'] = $skill;
        }
        $parent = api($this, 'admin', 'POST', 'curriculum-versions/'.$curriculum.'/nodes', $data, $admin)->assertCreated()->json('id');
    }
    api($this, 'admin', 'POST', 'curriculum-versions/'.$curriculum.'/publish', [], $admin)->assertOk();
    $data = ['scope' => 'school', 'kind' => 'multiple_choice', 'subject_id' => $subject, 'prompt' => ['text' => '7 × 8?', 'options' => [['id' => 'a', 'text' => '56'], ['id' => 'b', 'text' => '54']]], 'answer_spec' => ['optionIds' => ['a']], 'difficulty' => 3, 'expected_time_ms' => 10000, 'skills' => [['skill_version_id' => $skill, 'weight_bp' => 10000]]];
    $q = api($this, 'teacher', 'POST', 'questions', $data, $teacher)->assertCreated()->json();
    api($this, 'teacher', 'POST', 'questions/'.$q['id'].'/versions/'.$q['version_id'].'/publish', [], $teacher)->assertOk();
    $stage = ['title' => 'Stage 1', 'question_version_ids' => [$q['version_id']], 'question_count' => 1, 'min_accuracy' => 90, 'min_educational_score' => 80, 'successes_required' => 2, 'min_gap_seconds' => 3];
    $game = ['scope' => 'school', 'title' => 'Math Game', 'subject_id' => $subject, 'theme' => 'space', 'assessment' => ['mode' => 'embedded', 'accuracy_weight' => 60, 'speed_weight' => 40], 'stages' => [$stage, [...$stage, 'title' => 'Stage 2', 'successes_required' => 1]]];
    $wrongGame = $game;
    $wrongGame['subject_id'] = $otherSubject;
    $wrong = api($this, 'teacher', 'POST', 'games', $wrongGame, $teacher)->assertCreated()->json();
    api($this, 'teacher', 'POST', 'games/'.$wrong['id'].'/versions/'.$wrong['version_id'].'/publish', [], $teacher)->assertOk();
    api($this, 'teacher', 'POST', 'assignments', ['game_version_id' => $wrong['version_id'], 'classroom_id' => $class], $teacher)->assertNotFound();
    $g = api($this, 'teacher', 'POST', 'games', $game, $teacher)->assertCreated()->json();
    api($this, 'teacher', 'POST', 'assignments', ['game_version_id' => $g['version_id'], 'classroom_id' => $class], $teacher)->assertNotFound();
    api($this, 'teacher', 'POST', 'games/'.$g['id'].'/versions/'.$g['version_id'].'/publish', [], $teacher)->assertOk();
    $assignment = api($this, 'teacher', 'POST', 'assignments', ['game_version_id' => $g['version_id'], 'classroom_id' => $class, 'student_ids' => [$student], 'attempt_limit' => 3], $teacher)->assertCreated()->json('id');
    api($this, 'manager', 'GET', 'assignments/'.$assignment.'/report', [], $foreignManager)->assertNotFound();
    api($this, 'student', 'GET', 'assignments', [], $clients[1])->assertOk()->assertJsonPath('total', 0);
    $stages = api($this, 'student', 'GET', 'assignments/'.$assignment.'/stages', [], $clients[0])->assertOk()->json();
    expect($stages[0]['unlocked_at'])->not->toBeNull()->and($stages[1]['unlocked_at'])->toBeNull();
    api($this, 'student', 'POST', 'assignments/'.$assignment.'/sessions', ['stage_id' => $stages[1]['id'], 'request_id' => (string) Str::ulid()], $clients[0])->assertStatus(409);
    $run = function (bool $correct, bool $replay = false) use (&$clients, $assignment, $stages): void {
        $key = (string) Str::ulid();
        $session = api($this, 'student', 'POST', 'assignments/'.$assignment.'/sessions', ['stage_id' => $stages[0]['id'], 'request_id' => $key], $clients[0])->assertCreated()->json('id');
        api($this, 'student', 'POST', 'assignments/'.$assignment.'/sessions', ['stage_id' => $stages[0]['id'], 'request_id' => $key], $clients[0])->assertCreated()->assertJsonPath('id', $session);
        api($this, 'student', 'POST', 'sessions/'.$session.'/next', [], $clients[1])->assertNotFound();
        $item = api($this, 'student', 'POST', 'sessions/'.$session.'/next', [], $clients[0])->assertOk()->json('item');
        expect($item)->not->toHaveKey('answer_spec')->not->toHaveKey('correct')->not->toHaveKey('question_version_id');
        $complete = ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $session, 'type' => 'session.complete_requested', 'payload' => []];
        api($this, 'student', 'POST', 'sessions/'.$session.'/events', $complete, $clients[0])->assertStatus(409);
        $event = ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $session, 'itemId' => $item['id'], 'type' => 'answer.submitted', 'payload' => ['answer' => ['optionIds' => [$correct ? 'a' : 'b']]]];
        $this->travel(1)->seconds();
        $response = api($this, 'student', 'POST', 'sessions/'.$session.'/events', $event, $clients[0])->assertOk()->json();
        expect($response['display'])->not->toHaveKey('correct');
        if ($replay) {
            api($this, 'student', 'POST', 'sessions/'.$session.'/events', $event, $clients[0])->assertOk()->assertExactJson($response);
            $changed = $event;
            $changed['payload']['answer'] = ['optionIds' => [$correct ? 'b' : 'a']];
            api($this, 'student', 'POST', 'sessions/'.$session.'/events', $changed, $clients[0])->assertStatus(409);
        }
        api($this, 'student', 'POST', 'sessions/'.$session.'/next', [], $clients[0])->assertOk()->assertJsonPath('state', 'ready_to_complete');
        $done = api($this, 'student', 'POST', 'sessions/'.$session.'/events', $complete, $clients[0])->assertOk()->json();
        expect($done)->toBe(['state' => 'completed', 'game_score' => 1, 'reward' => $replay ? ['stars' => 1, 'coins' => 5] : null]);
        api($this, 'student', 'POST', 'sessions/'.$session.'/events', $complete, $clients[0])->assertOk()->assertExactJson($done);
    };
    $run(false, true);
    $run(true);
    api($this, 'student', 'GET', 'assignments/'.$assignment.'/stages', [], $clients[0])->assertOk()->assertJsonPath('1.unlocked_at', null);
    $this->travel(5)->seconds();
    $run(true);
    expect(api($this, 'student', 'GET', 'assignments/'.$assignment.'/stages', [], $clients[0])->assertOk()->json('1.unlocked_at'))->not->toBeNull();
    api($this, 'student', 'POST', 'assignments/'.$assignment.'/sessions', ['stage_id' => $stages[0]['id'], 'request_id' => (string) Str::ulid()], $clients[0])->assertStatus(409);
    api($this, 'student', 'GET', 'rewards', [], $clients[0])->assertOk()->assertJsonPath('stars', 1)->assertJsonPath('coins', 5)->assertJsonPath('badges.0', 'first_step');
    api($this, 'student', 'GET', 'rewards', [], $clients[1])->assertOk()->assertJsonPath('stars', 0);
    api($this, 'teacher', 'GET', 'rewards', [], $teacher)->assertForbidden();
    expect(DB::table('reward_grants')->where('assignment_id', $assignment)->count())->toBe(1);
    $report = api($this, 'teacher', 'GET', 'assignments/'.$assignment.'/report', [], $teacher)->assertOk()->assertJsonPath('total', 3)->json('data');
    expect(collect($report)->pluck('accuracy_bp')->sort()->values()->all())->toBe([0, 10000, 10000]);
    expect(collect($report)->pluck('game_score')->all())->toBe([1, 1, 1]);
    expect(DB::table('skill_evidence')->where('student_id', $student)->count())->toBe(3);
    api($this, 'teacher', 'GET', 'assignments/'.$assignment.'/skills', [], $teacher)->assertOk()->assertJsonPath('data.0.evidence_count', 3);

    api($this, 'teacher', 'GET', 'classrooms/'.$class.'/subjects', [], $teacher)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $subject);
    api($this, 'teacher', 'GET', 'classrooms/'.$class.'/skill-report?subject_id='.$subject, [], $teacher)->assertOk()->assertJsonPath('cells.0.observations', 3)->assertJsonPath('cells.0.state', 'insufficient_data')->assertJsonCount(2, 'roster');
    api($this, 'teacher', 'GET', 'classrooms/'.$class.'/skill-report?subject_id='.$otherSubject, [], $teacher)->assertNotFound();
    api($this, 'manager', 'GET', 'classrooms/'.$class.'/skill-report?subject_id='.$subject, [], $foreignManager)->assertNotFound();
    api($this, 'student', 'GET', 'classrooms/'.$class.'/skill-report?subject_id='.$subject, [], $clients[0])->assertForbidden();
    api($this, 'teacher', 'GET', 'assignments/'.$assignment.'/students/'.$student.'/mastery', [], $teacher)->assertOk()->assertJsonPath('skills.0.state', 'insufficient_data');
    api($this, 'teacher', 'GET', 'assignments/'.$assignment.'/students/'.$student2.'/mastery', [], $teacher)->assertNotFound();
    api($this, 'teacher', 'POST', 'assignments/'.$assignment.'/stage-overrides', ['student_id' => $student2, 'stage_id' => $stages[0]['id'], 'action' => 'approve', 'reason' => 'test'], $teacher)->assertNotFound();
    api($this, 'teacher', 'POST', 'assignments/'.$assignment.'/stage-overrides', ['student_id' => $student, 'stage_id' => $stages[1]['id'], 'action' => 'approve', 'reason' => 'manual approved'], $teacher)->assertOk();
    expect(DB::table('stage_overrides')->where('assignment_id', $assignment)->count())->toBe(1);

    $arithmetic = [...$game, 'title' => 'Generated multiplication', 'reward' => ['enabled' => false, 'stars' => 3, 'coins' => 100], 'assessment' => ['mode' => 'explicit', 'accuracy_weight' => 100, 'speed_weight' => 0], 'stages' => [[...$stage, 'question_version_ids' => [], 'question_count' => 2, 'successes_required' => 1, 'min_gap_seconds' => 0, 'generator' => ['operation' => 'multiply', 'a_min' => 7, 'a_max' => 8, 'b_min' => 7, 'b_max' => 8, 'difficulty' => 3, 'skill_version_id' => $skill, 'concept_skills' => ['arithmetic/multiply/7/8' => $skill]]]]];
    $invalid = $arithmetic;
    $invalid['stages'][0]['question_count'] = 5;
    api($this, 'teacher', 'POST', 'games', $invalid, $teacher)->assertUnprocessable();
    $ag = api($this, 'teacher', 'POST', 'games', $arithmetic, $teacher)->assertCreated()->json();
    api($this, 'teacher', 'POST', 'games/'.$ag['id'].'/versions/'.$ag['version_id'].'/publish', [], $teacher)->assertOk();
    $aa = api($this, 'teacher', 'POST', 'assignments', ['game_version_id' => $ag['version_id'], 'classroom_id' => $class, 'student_ids' => [$student2]], $teacher)->assertCreated()->json('id');
    $as = api($this, 'student', 'GET', 'assignments/'.$aa.'/stages', [], $clients[1])->assertOk()->json('0.id');
    $aid = api($this, 'student', 'POST', 'assignments/'.$aa.'/sessions', ['stage_id' => $as, 'request_id' => (string) Str::ulid()], $clients[1])->assertCreated()->json('id');
    for ($i = 0; $i < 2; $i++) {
        $item = api($this, 'student', 'POST', 'sessions/'.$aid.'/next', [], $clients[1])->assertOk()->json('item');
        expect($item['kind'])->toBe('arithmetic');
        expect($item)->not->toHaveKey('answer_spec');
        api($this, 'student', 'POST', 'sessions/'.$aid.'/events', ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $aid, 'itemId' => $item['id'], 'type' => 'answer.submitted', 'payload' => ['answer' => ['value' => $item['prompt']['a'] * $item['prompt']['b']]]], $clients[1])->assertOk()->assertJsonPath('display.correct', true);
    }
    api($this, 'student', 'POST', 'sessions/'.$aid.'/events', ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $aid, 'type' => 'session.complete_requested', 'payload' => []], $clients[1])->assertOk();
    expect(DB::table('game_session_items')->where('session_id', $aid)->whereNull('question_version_id')->count())->toBe(2);
    expect(DB::table('game_session_items')->where('session_id', $aid)->distinct()->count('variant_key'))->toBe(2);
    expect(DB::table('game_sessions')->where('id', $aid)->value('accuracy_bp'))->toBe(10000);
    api($this, 'student', 'GET', 'rewards', [], $clients[1])->assertOk()->assertJsonPath('stars', 0);

    // Four reusable bank engines in the same game, with no correct answers in public prompts.
    $options = [['id' => 'a', 'text' => 'A'], ['id' => 'b', 'text' => 'B']];
    $items = [['id' => 'x', 'text' => 'X'], ['id' => 'y', 'text' => 'Y']];
    $pairs = ['pairs' => [['itemId' => 'x', 'optionId' => 'a'], ['itemId' => 'y', 'optionId' => 'b']]];
    $definitions = [
        'fill_in_blank' => [['text' => 'جای خالی'], ['text' => 'کیک ۷']],
        'sequencing' => [['text' => 'Sort', 'options' => $options], ['optionIds' => ['a', 'b']]],
        'matching' => [['text' => 'Match', 'options' => $options, 'items' => $items], $pairs],
        'classification' => [['text' => 'Classify', 'options' => $options, 'items' => $items], ['pairs' => [['itemId' => 'x', 'optionId' => 'a'], ['itemId' => 'y', 'optionId' => 'a']]]],
    ];
    $versions = [];
    foreach ($definitions as $kind => [$prompt, $answer]) {
        $created = api($this, 'teacher', 'POST', 'questions', [...$data, 'kind' => $kind, 'prompt' => $prompt, 'answer_spec' => $answer], $teacher)->assertCreated()->json();
        api($this, 'teacher', 'POST', 'questions/'.$created['id'].'/versions/'.$created['version_id'].'/publish', [], $teacher)->assertOk();
        $versions[] = $created['version_id'];
    }
    $mixed = api($this, 'teacher', 'POST', 'games', [...$arithmetic, 'title' => 'Mixed engines', 'stages' => [[...$stage, 'question_version_ids' => $versions, 'question_count' => 4, 'successes_required' => 1, 'min_gap_seconds' => 0]]], $teacher)->assertCreated()->json();
    api($this, 'teacher', 'POST', 'games/'.$mixed['id'].'/versions/'.$mixed['version_id'].'/publish', [], $teacher)->assertOk();
    $mixedAssignment = api($this, 'teacher', 'POST', 'assignments', ['game_version_id' => $mixed['version_id'], 'classroom_id' => $class, 'student_ids' => [$student2]], $teacher)->assertCreated()->json('id');
    $mixedStage = api($this, 'student', 'GET', 'assignments/'.$mixedAssignment.'/stages', [], $clients[1])->assertOk()->json('0.id');
    $mixedSession = api($this, 'student', 'POST', 'assignments/'.$mixedAssignment.'/sessions', ['stage_id' => $mixedStage, 'request_id' => (string) Str::ulid()], $clients[1])->assertCreated()->json('id');
    for ($i = 0; $i < 4; $i++) {
        $item = api($this, 'student', 'POST', 'sessions/'.$mixedSession.'/next', [], $clients[1])->assertOk()->json('item');
        expect($item)->not->toHaveKey('answer_spec');
        $answer = $definitions[$item['kind']][1];
        api($this, 'student', 'POST', 'sessions/'.$mixedSession.'/events', ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $mixedSession, 'itemId' => $item['id'], 'type' => 'answer.submitted', 'payload' => ['answer' => $answer]], $clients[1])->assertOk()->assertJsonPath('display.correct', true);
    }
    api($this, 'student', 'POST', 'sessions/'.$mixedSession.'/events', ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $mixedSession, 'type' => 'session.complete_requested', 'payload' => []], $clients[1])->assertOk()->assertJsonPath('accuracy_bp', 10000);

    // Repeated spaced sessions of four items build enough evidence for mastery.
    $pool = [$q['version_id']];
    for ($i = 0; $i < 3; $i++) {
        $revision = $data;
        $revision['prompt']['text'] = 'Variation '.$i;
        $version = api($this, 'teacher', 'POST', 'questions/'.$q['id'].'/versions', $revision, $teacher)->assertCreated()->json('id');
        api($this, 'teacher', 'POST', 'questions/'.$q['id'].'/versions/'.$version.'/publish', [], $teacher)->assertOk();
        $pool[] = $version;
    }
    config(['session.lifetime' => 10080]);
    $masteryStage = [...$stage, 'question_version_ids' => $pool, 'question_count' => 4, 'min_gap_seconds' => 0, 'successes_required' => 1, 'require_all_mastered' => true];
    $masteryGame = [...$game, 'assessment' => ['mode' => 'explicit', 'accuracy_weight' => 100, 'speed_weight' => 0, 'purpose' => 'practice', 'adaptive' => ['enabled' => true, 'weak' => 60, 'consolidating' => 25, 'review' => 15]], 'stages' => [$masteryStage, [...$masteryStage, 'title' => 'Next']]];
    $mg = api($this, 'teacher', 'POST', 'games', $masteryGame, $teacher)->assertCreated()->json();
    api($this, 'teacher', 'POST', 'games/'.$mg['id'].'/versions/'.$mg['version_id'].'/publish', [], $teacher)->assertOk();
    $ma = api($this, 'teacher', 'POST', 'assignments', ['game_version_id' => $mg['version_id'], 'classroom_id' => $class, 'student_ids' => [$student]], $teacher)->assertCreated()->json('id');
    $ms = api($this, 'student', 'GET', 'assignments/'.$ma.'/stages', [], $clients[0])->assertOk()->json();
    $practice = function (bool $correct) use (&$clients, $ma, $ms): void {
        $sid = api($this, 'student', 'POST', 'assignments/'.$ma.'/sessions', ['stage_id' => $ms[0]['id'], 'request_id' => (string) Str::ulid()], $clients[0])->assertCreated()->json('id');
        for ($i = 0; $i < 4; $i++) {
            $item = api($this, 'student', 'POST', 'sessions/'.$sid.'/next', [], $clients[0])->assertOk()->json('item');
            api($this, 'student', 'POST', 'sessions/'.$sid.'/events', ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $sid, 'itemId' => $item['id'], 'type' => 'answer.submitted', 'payload' => ['answer' => ['optionIds' => [$correct ? 'a' : 'b']]]], $clients[0])->assertOk()->assertJsonPath('display.correct', $correct);
        }
        api($this, 'student', 'POST', 'sessions/'.$sid.'/events', ['schemaVersion' => 1, 'eventId' => (string) Str::ulid(), 'sessionId' => $sid, 'type' => 'session.complete_requested', 'payload' => []], $clients[0])->assertOk();
    };
    $practice(true);
    api($this, 'student', 'GET', 'assignments/'.$ma.'/stages', [], $clients[0])->assertOk()->assertJsonPath('1.unlocked_at', null);
    $this->travel(65)->minutes();
    $practice(true);
    $this->travel(130)->minutes();
    $practice(true);
    api($this, 'teacher', 'GET', 'assignments/'.$ma.'/students/'.$student.'/mastery', [], $teacher)->assertOk()->assertJsonPath('skills.0.state', 'mastered');
    expect(api($this, 'student', 'GET', 'assignments/'.$ma.'/stages', [], $clients[0])->assertOk()->json('1.unlocked_at'))->not->toBeNull();
    expect(DB::table('skill_review_schedules')->where('student_id', $student)->count())->toBe(1);
    // Refresh expired student session after time jump.
    $this->travel(2)->days();
    $token = api($this, 'manager', 'POST', 'classrooms/'.$class.'/students/'.$student.'/access-link', [], $manager);
    // Manager session may have expired in a real database; renew role sessions for this future review.
    if ($token->status() !== 201) {
        $manager = login($this, 'manager', 'manager-runtime', $school);
        $token = api($this, 'manager', 'POST', 'classrooms/'.$class.'/students/'.$student.'/access-link', [], $manager);
    }
    $clients[0] = [];
    api($this, 'student', 'GET', 'csrf', [], $clients[0])->assertOk();
    api($this, 'student', 'POST', 'exchange', ['token' => $token->assertCreated()->json('token')], $clients[0])->assertOk();
    expect(collect(api($this, 'student', 'GET', 'recommended-assignments', [], $clients[0])->assertOk()->json())->pluck('id')->all())->toContain($ma);
    $practice(false);
    expect((bool) DB::table('skill_review_schedules')->where('student_id', $student)->value('needs_review_practice'))->toBeTrue();
    $this->travelBack();
});

it('changes only the authenticated admin password and invalidates previous admin sessions', function (): void {
    $first = login($this, 'admin', 'root-test');
    $second = login($this, 'admin', 'root-test');
    $data = ['current_password' => 'incorrect', 'password' => 'NewPassword123456', 'password_confirmation' => 'NewPassword123456'];
    api($this, 'admin', 'PATCH', 'account/password', $data, $first)->assertUnprocessable();
    $data['current_password'] = 'Testing123456';
    api($this, 'admin', 'PATCH', 'account/password', $data, $first)->assertOk();
    api($this, 'admin', 'GET', 'me', [], $first)->assertUnauthorized();
    api($this, 'admin', 'GET', 'me', [], $second)->assertUnauthorized();
    $fresh = [];
    api($this, 'admin', 'GET', 'csrf', [], $fresh)->assertOk();
    api($this, 'admin', 'POST', 'login', ['username' => 'root-test', 'password' => 'Testing123456'], $fresh)->assertUnauthorized();
    api($this, 'admin', 'POST', 'login', ['username' => 'root-test', 'password' => 'NewPassword123456'], $fresh)->assertOk();
});

it('resets an active admin password from the console and revokes existing sessions', function (): void {
    $old = login($this, 'admin', 'root-test');
    $this->artisan('yadolia:reset-admin-password', ['username' => 'ROOT-TEST'])
        ->expectsQuestion('New password', 'NewConsolePassword123')
        ->expectsQuestion('Confirm password', 'NewConsolePassword123')
        ->assertSuccessful();

    $admin = DB::table('users')->where('username', 'root-test')->first();
    expect(Hash::check('NewConsolePassword123', $admin->password))->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $admin->id, 'action' => 'admin.password.reset']);
    api($this, 'admin', 'GET', 'me', [], $old)->assertUnauthorized();
    $fresh = [];
    api($this, 'admin', 'GET', 'csrf', [], $fresh)->assertOk();
    api($this, 'admin', 'POST', 'login', ['username' => 'root-test', 'password' => 'Testing123456'], $fresh)->assertUnauthorized();
    api($this, 'admin', 'POST', 'login', ['username' => 'root-test', 'password' => 'NewConsolePassword123'], $fresh)->assertOk();
});

it('rejects admin login when the password exceeds the hashing byte limit', function (): void {
    $password = str_repeat('a', 72);
    DB::table('users')->where('username', 'root-test')->update(['password' => Hash::make($password)]);
    $client = [];
    api($this, 'admin', 'GET', 'csrf', [], $client)->assertOk();
    api($this, 'admin', 'POST', 'login', ['username' => 'root-test', 'password' => $password.'b'], $client)->assertUnauthorized();
    api($this, 'admin', 'POST', 'login', ['username' => 'root-test', 'password' => $password], $client)->assertOk();
});

it('rejects a console reset for a non-admin or unconfirmed password', function (): void {
    $hash = DB::table('users')->where('username', 'root-test')->value('password');
    $this->artisan('yadolia:reset-admin-password', ['username' => 'root-test'])
        ->expectsQuestion('New password', 'NewConsolePassword123')
        ->expectsQuestion('Confirm password', 'DifferentPassword123')
        ->assertFailed();
    DB::table('users')->where('username', 'root-test')->update(['super_admin' => false]);
    $this->artisan('yadolia:reset-admin-password', ['username' => 'root-test'])
        ->expectsQuestion('New password', 'NewConsolePassword123')
        ->expectsQuestion('Confirm password', 'NewConsolePassword123')
        ->assertFailed();
    expect(DB::table('users')->where('username', 'root-test')->value('password'))->toBe($hash);
    $this->assertDatabaseMissing('audit_logs', ['action' => 'admin.password.reset']);
});

it('allows admin CRUD for unused plans and denies school managers', function (): void {
    $admin = login($this, 'admin', 'root-test');
    [$school, $manager] = createSchool($this, $admin, 'crud');
    $plan = ['key' => 'crud-plan', 'title' => 'Plan', 'max_classrooms' => 10, 'max_students_per_classroom' => 20];
    $id = api($this, 'admin', 'POST', 'plans', $plan, $admin)->assertCreated()->json('id');
    $plan['title'] = 'Updated';
    api($this, 'manager', 'PATCH', 'plans/'.$id, $plan, $manager)->assertForbidden();
    api($this, 'manager', 'PATCH', 'account/password', [], $manager)->assertUnprocessable();
    api($this, 'admin', 'PATCH', 'plans/'.$id, $plan, $admin)->assertOk();
    api($this, 'admin', 'DELETE', 'plans/'.$id, [], $admin)->assertOk();
    api($this, 'admin', 'PATCH', 'schools/'.$school, ['name' => 'New name', 'active' => true], $admin)->assertOk();
    api($this, 'admin', 'DELETE', 'schools/'.$school, [], $admin)->assertOk();
    api($this, 'manager', 'GET', 'me', [], $manager)->assertUnauthorized();
    expect(DB::table('schools')->where('id', $school)->exists())->toBeTrue();
});

it('seeds three school managers and requires changing the initial password before access', function (): void {
    config(['yadolia.initial_manager_password' => 'TemporaryTestPassword']);
    $this->seed();
    $school = DB::table('schools')->where('slug', 'ofogh')->first();
    expect($school->name)->toBe('مدرسه افق');
    expect(DB::table('schools')->whereIn('slug', ['ofogh', 'mehr', 'emam'])->count())->toBe(3);
    $user = DB::table('users')->where('username', 'pirayesh')->first();
    expect($user->name)->toBe('خانم پیرایش');

    $client = [];
    api($this, 'manager', 'GET', 'csrf', [], $client)->assertOk();
    api($this, 'manager', 'POST', 'login', ['username' => 'pirayesh', 'password' => 'TemporaryTestPassword'], $client)->assertOk();
    api($this, 'manager', 'GET', 'me', [], $client)->assertOk()->assertJsonPath('must_change_password', true)->assertJsonPath('id', $user->id);
    api($this, 'manager', 'GET', 'classrooms', [], $client)->assertForbidden();
    api($this, 'manager', 'PATCH', 'account/password', ['current_password' => 'TemporaryTestPassword', 'password' => 'NewManagerPassword123', 'password_confirmation' => 'NewManagerPassword123'], $client)->assertOk();
    api($this, 'manager', 'GET', 'me', [], $client)->assertUnauthorized();

    $this->seed();
    expect(DB::table('users')->where('username', 'pirayesh')->value('id'))->toBe($user->id);
    api($this, 'manager', 'GET', 'csrf', [], $client)->assertOk();
    api($this, 'manager', 'POST', 'login', ['username' => 'pirayesh', 'password' => 'TemporaryTestPassword'], $client)->assertUnauthorized();
    api($this, 'manager', 'POST', 'login', ['username' => 'pirayesh', 'password' => 'NewManagerPassword123'], $client)->assertOk();
    api($this, 'manager', 'GET', 'me', [], $client)->assertOk()->assertJsonPath('must_change_password', false);
    api($this, 'manager', 'GET', 'classrooms', [], $client)->assertOk();

    $admin = login($this, 'admin', 'root-test');
    api($this, 'admin', 'GET', 'schools', [], $admin)->assertOk()->assertJsonFragment(['manager_id' => $user->id, 'manager_name' => 'خانم پیرایش']);
    $other = DB::table('users')->where('username', 'dindar')->value('id');
    api($this, 'admin', 'PATCH', 'schools/'.$school->id, ['name' => $school->name, 'active' => true, 'manager_id' => $other, 'manager_name' => 'نام نادرست'], $admin)->assertUnprocessable();
    api($this, 'admin', 'PATCH', 'schools/'.$school->id, ['name' => $school->name, 'active' => true, 'manager_id' => $user->id, 'manager_name' => 'خانم پیرایش'], $admin)->assertOk();
});

it('allows an admin to assign one manager to multiple schools and requires an authorized selection after login', function (): void {
    $admin = login($this, 'admin', 'root-test');
    $profile = [
        'first_name' => 'Test', 'last_name' => 'Manager', 'username' => 'multi-manager',
        'national_id' => '1234567891', 'mobile' => '09123456789', 'password' => 'Testing123456',
        'active' => true, 'manager_candidate' => true, 'super_admin' => false,
    ];
    $managerId = api($this, 'admin', 'POST', 'users', $profile, $admin)->assertCreated()->json('id');
    $grade = DB::table('grades')->where('level', 4)->value('id');
    $schoolIds = [];
    foreach (['multi-first', 'multi-second'] as $slug) {
        $schoolIds[] = api($this, 'admin', 'POST', 'schools', ['name' => $slug, 'slug' => $slug,
            'address' => 'School address', 'grade_ids' => [$grade], 'manager_id' => $managerId], $admin)->assertCreated()->json('id');
    }
    expect(DB::table('memberships')->where('user_id', $managerId)->count())->toBe(2);
    expect(Hash::check('Testing123456', DB::table('users')->where('id', $managerId)->value('password')))->toBeTrue();
    api($this, 'admin', 'DELETE', 'users/'.$managerId, [], $admin)->assertConflict();
    $manager = [];
    api($this, 'manager', 'GET', 'csrf', [], $manager)->assertOk();
    api($this, 'manager', 'POST', 'login', ['username' => 'multi-manager', 'password' => 'Testing123456', 'choose_school' => true], $manager)->assertOk()->assertJsonPath('school_id', null);
    api($this, 'manager', 'GET', 'me', [], $manager)->assertOk()->assertJsonPath('school_id', null);
    api($this, 'manager', 'GET', 'classrooms', [], $manager)->assertForbidden();
    api($this, 'manager', 'GET', 'available-schools', [], $manager)->assertOk()->assertJsonCount(2);
    api($this, 'manager', 'POST', 'select-school', ['school_id' => '999999'], $manager)->assertForbidden();
    api($this, 'manager', 'POST', 'select-school', ['school_id' => $schoolIds[0]], $manager)->assertOk()->assertJsonPath('school_id', $schoolIds[0]);
    api($this, 'manager', 'GET', 'grades', [], $manager)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $grade);
    api($this, 'manager', 'GET', 'users', [], $manager)->assertForbidden();
    api($this, 'manager', 'GET', 'classrooms', [], $manager)->assertOk();
    api($this, 'manager', 'POST', 'select-school', ['school_id' => $schoolIds[1]], $manager)->assertConflict();
    api($this, 'manager', 'POST', 'logout', [], $manager)->assertOk();
    api($this, 'manager', 'POST', 'login', ['username' => 'multi-manager', 'password' => 'Testing123456', 'choose_school' => true], $manager)->assertOk();
    api($this, 'manager', 'POST', 'select-school', ['school_id' => $schoolIds[1]], $manager)->assertOk()->assertJsonPath('school_id', $schoolIds[1]);
});

it('protects the last active administrator and preserves disabled user history', function (): void {
    $admin = login($this, 'admin', 'root-test');
    $second = api($this, 'admin', 'POST', 'users', [
        'first_name' => 'Second', 'last_name' => 'Admin', 'username' => 'second-admin', 'national_id' => '1234567891',
        'mobile' => '09123456789', 'password' => 'Testing123456', 'active' => true, 'manager_candidate' => false, 'super_admin' => true,
    ], $admin)->assertCreated()->json('id');
    api($this, 'admin', 'DELETE', 'users/'.$second, [], $admin)->assertOk();
    expect(DB::table('users')->where('id', $second)->value('active'))->toBe(0);
    api($this, 'admin', 'DELETE', 'users/'.DB::table('users')->where('username', 'root-test')->value('id'), [], $admin)->assertConflict();
    api($this, 'admin', 'PATCH', 'users/'.DB::table('users')->where('username', 'root-test')->value('id'), [
        'first_name' => 'Root', 'last_name' => 'Admin', 'username' => 'root-test', 'national_id' => null, 'mobile' => null,
        'password' => null, 'active' => false, 'manager_candidate' => false, 'super_admin' => false,
    ], $admin)->assertConflict();
    expect(DB::table('audit_logs')->where('entity_id', $second)->where('action', 'admin.user.disabled')->exists())->toBeTrue();
});

it('creates a fully credentialed manager inline and requires explicit school selection even for one school', function (): void {
    $admin = login($this, 'admin', 'root-test');
    $grade = DB::table('grades')->where('level', 4)->value('id');
    $school = api($this, 'admin', 'POST', 'schools', [
        'name' => 'Inline School', 'slug' => 'inline-school', 'address' => 'School address', 'grade_ids' => [$grade],
        'manager' => [
            'first_name' => 'Inline', 'last_name' => 'Manager', 'national_id' => '1234567891', 'mobile' => '09123456789',
            'username' => 'inline-manager', 'password' => 'Testing123456',
        ],
    ], $admin)->assertCreated()->json();
    expect($school['invitation_token'])->toBeNull();
    $user = DB::table('users')->where('username', 'inline-manager')->first();
    expect($user->name)->toBe('Inline Manager')->and(Hash::check('Testing123456', $user->password))->toBeTrue();
    expect(DB::table('memberships')->where('school_id', $school['id'])->where('user_id', $user->id)->exists())->toBeTrue();

    $manager = [];
    api($this, 'manager', 'GET', 'csrf', [], $manager)->assertOk();
    api($this, 'manager', 'POST', 'login', ['username' => 'inline-manager', 'password' => 'Testing123456', 'choose_school' => true], $manager)->assertOk()->assertJsonPath('school_id', null);
    api($this, 'manager', 'GET', 'available-schools', [], $manager)->assertOk()->assertJsonCount(1);
    api($this, 'manager', 'POST', 'select-school', ['school_id' => $school['id']], $manager)->assertOk()->assertJsonPath('school_id', $school['id']);
    api($this, 'manager', 'GET', 'me', [], $manager)->assertOk()->assertJsonPath('school_id', $school['id']);
    api($this, 'manager', 'GET', 'grades', [], $manager)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $grade);
});

it('keeps school managers out of the system admin and blocks assigning admins as managers', function (): void {
    $admin = login($this, 'admin', 'root-test');
    $managerId = api($this, 'admin', 'POST', 'users', [
        'first_name' => 'School', 'last_name' => 'Manager', 'username' => 'protected-manager', 'national_id' => '1234567891',
        'mobile' => '09123456789', 'password' => 'Testing123456', 'active' => true, 'manager_candidate' => true, 'super_admin' => false,
    ], $admin)->assertCreated()->json('id');
    $grade = DB::table('grades')->where('level', 4)->value('id');
    $school = api($this, 'admin', 'POST', 'schools', ['name' => 'Protected School', 'slug' => 'protected-school', 'address' => 'School address', 'grade_ids' => [$grade], 'manager_id' => $managerId], $admin)->assertCreated()->json();
    $profile = [
        'first_name' => 'School', 'last_name' => 'Manager', 'username' => 'protected-manager', 'national_id' => '1234567891',
        'mobile' => '09123456789', 'password' => null, 'active' => true, 'manager_candidate' => true, 'super_admin' => true,
    ];
    api($this, 'admin', 'PATCH', 'users/'.$managerId, $profile, $admin)->assertStatus(422);
    DB::table('users')->where('id', $managerId)->update(['super_admin' => true]);
    $adminAttempt = [];
    api($this, 'admin', 'GET', 'csrf', [], $adminAttempt)->assertOk();
    api($this, 'admin', 'POST', 'login', ['username' => 'protected-manager', 'password' => 'Testing123456'], $adminAttempt)->assertUnauthorized();

    $systemAdminId = api($this, 'admin', 'POST', 'users', [
        'first_name' => 'System', 'last_name' => 'Admin', 'username' => 'protected-admin', 'national_id' => null,
        'mobile' => null, 'password' => 'Testing123456', 'active' => true, 'manager_candidate' => false, 'super_admin' => true,
    ], $admin)->assertCreated()->json('id');
    api($this, 'admin', 'POST', 'schools', ['name' => 'Invalid School', 'slug' => 'invalid-school', 'address' => 'School address', 'grade_ids' => [$grade], 'manager_id' => $systemAdminId], $admin)->assertStatus(422);
    expect($school['manager_id'])->toBe($managerId);
});

it('provides admin CRUD for grade-scoped skills and protects referenced history', function (): void {
    $admin = login($this, 'admin', 'root-test');
    $system = DB::table('education_systems')->where('code', 'ir')->first();
    $subject = DB::table('subjects')->join('grades', 'grades.id', '=', 'subjects.grade_id')->where('grades.level', 4)->where('subjects.title', 'ریاضی')->first(['subjects.id', 'subjects.grade_id']);

    $created = api($this, 'admin', 'POST', 'education-systems/'.$system->id.'/skills', [
        'subject_id' => $subject->id, 'stable_code' => 'test.grade4.math.fractions', 'title' => 'درک کسرها',
        'definition' => 'نمایش و مقایسه کسرهای ساده', 'expected_time_ms' => 60000,
    ], $admin)->assertCreated()->json('id');
    $skillId = DB::table('skill_versions')->where('id', $created)->value('skill_id');

    api($this, 'admin', 'GET', 'skills?grade_id='.$subject->grade_id.'&subject_id='.$subject->id, [], $admin)
        ->assertOk()->assertJsonPath('data.0.subject_id', (string) $subject->id);
    api($this, 'admin', 'PATCH', 'skills/'.$skillId, ['title' => 'درک و مقایسه کسرها', 'expected_time_ms' => 90000], $admin)
        ->assertOk()->assertJsonPath('message', 'مهارت ذخیره شد.');
    expect(DB::table('skill_versions')->where('skill_id', $skillId)->count())->toBe(1);

    $version = DB::table('curriculum_versions')->insertGetId(['system_id' => $system->id, 'version' => 999, 'title' => 'test-skill-published', 'published_at' => now()]);
    DB::table('curriculum_nodes')->insert(['version_id' => $version, 'parent_id' => null, 'kind' => 'skill', 'title' => 'درک و مقایسه کسرها', 'position' => 0, 'skill_version_id' => DB::table('skill_versions')->where('skill_id', $skillId)->max('id')]);
    api($this, 'admin', 'PATCH', 'skills/'.$skillId, ['title' => 'نسخه دوم کسرها'], $admin)->assertOk();
    expect(DB::table('skill_versions')->where('skill_id', $skillId)->count())->toBe(2);
    api($this, 'admin', 'DELETE', 'skills/'.$skillId, [], $admin)->assertConflict();
});
