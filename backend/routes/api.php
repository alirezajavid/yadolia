<?php

declare(strict_types=1);

use App\Modules\Analytics\Http\ReportController;
use App\Modules\Assignment\Http\AssignmentController;
use App\Modules\Curriculum\Http\CatalogController;
use App\Modules\Curriculum\Http\CurriculumController;
use App\Modules\Game\Http\GameController;
use App\Modules\Game\Http\RuntimeController;
use App\Modules\Identity\Http\AuthController;
use App\Modules\QuestionBank\Http\QuestionController;
use App\Modules\Reward\Http\RewardController;
use App\Modules\School\Http\SchoolController;
use App\Shared\Auth\RequireRoleSession;
use App\Shared\Auth\RoleCsrf;
use App\Shared\Auth\RoleOrigin;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', function () {
        DB::select('SELECT 1');

        return response()->json(['status' => 'ok', 'api_version' => 'v1', 'version' => trim(file_get_contents(base_path('VERSION')))]);
    });
    Route::post('public/school-requests', [SchoolController::class, 'requestSchool'])->middleware('throttle:5,1,school-request');
    Route::prefix('{role}')->where(['role' => 'admin|manager|teacher|student|parent'])
        ->middleware([RoleOrigin::class, EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, RoleCsrf::class])
        ->group(function (): void {
            Route::get('csrf', [AuthController::class, 'csrf'])->middleware('throttle:60,1,csrf');
            Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1,login');
            Route::post('exchange', [AuthController::class, 'exchange'])->middleware('throttle:10,1,exchange');
            Route::post('redeem-invitation', [AuthController::class, 'redeem'])->middleware('throttle:10,1,redeem');
            Route::middleware(RequireRoleSession::class)->group(function (): void {
                Route::get('me', [AuthController::class, 'me']);
                Route::post('logout', [AuthController::class, 'logout']);
                Route::get('schools', [SchoolController::class, 'index']);
                Route::post('schools', [SchoolController::class, 'create']);
                Route::get('school-requests', [SchoolController::class, 'requests']);
                Route::get('plans', [SchoolController::class, 'planIndex']);
                Route::post('plans', [SchoolController::class, 'planCreate']);
                Route::post('schools/{school}/subscription', [SchoolController::class, 'activate'])->whereUlid('school');
                Route::get('school', [SchoolController::class, 'school']);
                Route::patch('school/branding', [SchoolController::class, 'branding']);
                Route::get('subscription', [SchoolController::class, 'subscription']);
                Route::get('staff', [SchoolController::class, 'staff']);
                Route::post('staff', [SchoolController::class, 'inviteStaff']);
                Route::get('academic-years', [SchoolController::class, 'years']);
                Route::post('academic-years', [SchoolController::class, 'createYear']);
                Route::get('classrooms', [SchoolController::class, 'classrooms']);
                Route::post('classrooms', [SchoolController::class, 'createClass']);
                Route::get('classrooms/{classroom}/teacher-assignments', [SchoolController::class, 'assignments'])->whereUlid('classroom');
                Route::post('classrooms/{classroom}/teacher-assignments', [SchoolController::class, 'assign'])->whereUlid('classroom');
                Route::get('classrooms/{classroom}/students', [SchoolController::class, 'students'])->whereUlid('classroom');
                Route::post('classrooms/{classroom}/students', [SchoolController::class, 'createStudent'])->whereUlid('classroom');
                Route::post('classrooms/{classroom}/students/{student}/access-link', [SchoolController::class, 'issueLink'])->whereUlid(['classroom', 'student']);
                Route::delete('classrooms/{classroom}/students/{student}/access-link', [SchoolController::class, 'revokeLink'])->whereUlid(['classroom', 'student']);
                Route::patch('school/student-auth-mode', [SchoolController::class, 'authMode']);
                Route::post('classrooms/{classroom}/archive', [SchoolController::class, 'archiveClass'])->whereUlid('classroom');
                Route::delete('classrooms/{classroom}/teacher-assignments/{assignment}', [SchoolController::class, 'endAssignment'])->whereUlid(['classroom', 'assignment']);
                Route::delete('classrooms/{classroom}/students/{student}', [SchoolController::class, 'endEnrollment'])->whereUlid(['classroom', 'student']);
                Route::post('parents/{parent}/children/{student}', [SchoolController::class, 'verifyParent'])->whereUlid(['parent', 'student']);
                Route::delete('parents/{parent}/children/{student}', [SchoolController::class, 'revokeParent'])->whereUlid(['parent', 'student']);
                Route::get('children', [SchoolController::class, 'children']);
                Route::get('education-systems', [CatalogController::class, 'systems']);
                Route::post('education-systems', [CatalogController::class, 'createSystem']);
                Route::get('education-systems/{system}/versions', [CatalogController::class, 'versions'])->whereUlid('system');
                Route::post('education-systems/{system}/versions', [CatalogController::class, 'createVersion'])->whereUlid('system');
                Route::post('education-systems/{system}/skills', [CatalogController::class, 'createSkill'])->whereUlid('system');
                Route::get('curriculum-versions/{version}/nodes', [CatalogController::class, 'nodes'])->whereUlid('version');
                Route::post('curriculum-versions/{version}/nodes', [CatalogController::class, 'createNode'])->whereUlid('version');
                Route::post('curriculum-versions/{version}/publish', [CatalogController::class, 'publish'])->whereUlid('version');
                Route::get('question-versions', [QuestionController::class, 'versionIndex']);
                Route::get('questions', [QuestionController::class, 'list']);
                Route::post('questions', [QuestionController::class, 'create']);
                Route::get('questions/{question}/versions', [QuestionController::class, 'versions'])->whereUlid('question');
                Route::post('questions/{question}/versions', [QuestionController::class, 'revise'])->whereUlid('question');
                Route::get('questions/{question}/versions/{questionVersion}', [QuestionController::class, 'version'])->whereUlid(['question', 'questionVersion']);
                Route::post('questions/{question}/versions/{questionVersion}/publish', [QuestionController::class, 'publish'])->whereUlid(['question', 'questionVersion']);
                Route::get('game-contract', [GameController::class, 'contract']);
                Route::get('games', [GameController::class, 'index']);
                Route::post('games', [GameController::class, 'create']);
                Route::post('games/{game}/versions', [GameController::class, 'revise'])->whereUlid('game');
                Route::get('game-versions/{version}', [GameController::class, 'details'])->whereUlid('version');
                Route::post('games/{game}/versions/{version}/publish', [GameController::class, 'publish'])->whereUlid(['game', 'version']);
                Route::get('assignments', [AssignmentController::class, 'index']);
                Route::post('assignments', [AssignmentController::class, 'create']);
                Route::get('assignments/{assignment}/stages', [AssignmentController::class, 'stages'])->whereUlid('assignment');
                Route::post('assignments/{assignment}/sessions', [RuntimeController::class, 'start'])->whereUlid('assignment');
                Route::post('sessions/{session}/next', [RuntimeController::class, 'next'])->whereUlid('session');
                Route::post('sessions/{session}/events', [RuntimeController::class, 'event'])->whereUlid('session');
                Route::get('classrooms/{classroom}/subjects', [ReportController::class, 'subjects'])->whereUlid('classroom');
                Route::get('classrooms/{classroom}/skill-report', [ReportController::class, 'classroom'])->whereUlid('classroom');
                Route::get('children/{student}/skill-report', [ReportController::class, 'child'])->whereUlid('student');
                Route::get('assignments/{assignment}/report', [ReportController::class, 'report'])->whereUlid('assignment');
                Route::get('assignments/{assignment}/skills', [ReportController::class, 'skills'])->whereUlid('assignment');
                Route::post('assignments/{assignment}/stage-overrides', [AssignmentController::class, 'overrideStage'])->whereUlid('assignment');
                Route::get('assignments/{assignment}/students/{student}/mastery', [ReportController::class, 'mastery'])->whereUlid(['assignment', 'student']);
                Route::get('rewards', [RewardController::class, 'index']);
                Route::get('recommended-assignments', [AssignmentController::class, 'recommendations']);
                Route::get('grades', [CurriculumController::class, 'grades']);
                Route::get('grades/{grade}/subjects', [CurriculumController::class, 'subjects'])->whereUlid('grade');
                Route::post('grades/{grade}/subjects', [CurriculumController::class, 'createSubject'])->whereUlid('grade');
            });
        });
});
