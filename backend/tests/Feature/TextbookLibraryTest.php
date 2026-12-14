<?php

declare(strict_types=1);

use App\Modules\Library\Application\TextbookImporter;
use App\Modules\Library\Http\LibraryController;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Database\Seeders\IranEducationStructureSeeder;
use Database\Seeders\IranSchoolCatalogSeeder;
use Database\Seeders\IranTextbookSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

it('seeds the education hierarchy and imports shared textbook editions without duplicates', function (): void {
    $this->seed([IranSchoolCatalogSeeder::class, IranEducationStructureSeeder::class]);
    expect(DB::table('education_stages')->count())->toBe(3);
    expect(DB::table('education_branches')->count())->toBe(3);
    expect(DB::table('education_tracks')->count())->toBe(4);
    $record = ['official_code' => 'fixture', 'edition' => '1405', 'title' => 'کتاب آزمایشی', 'source_url' => 'https://example.test/book.pdf', 'published' => true, 'placements' => [
        ['subject_id' => DB::table('subjects')->where('title', 'فارسی')->where('grade_id', DB::table('grades')->where('level', 1)->value('id'))->value('id')],
    ]];
    $importer = app(TextbookImporter::class);
    $importer->import([$record]);
    $importer->import([$record]);
    expect(DB::table('textbooks')->count())->toBe(1);
    expect(DB::table('textbooks')->whereNotNull('subject_id')->count())->toBe(1);
    $request = Request::create('/api/v1/admin/library');
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Admin, null, null));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(1);
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Student, '999999', '999999'));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(0);
});

it('imports the official source inventory as unpublished and preserves reviewed publication', function (): void {
    $this->seed([IranSchoolCatalogSeeder::class, IranEducationStructureSeeder::class]);
    $record = ['id' => '123', 'title' => 'کتاب آزمایشی', 'year' => 'سال تحصیلی: 1405-1406', 'grades' => ['01', '10'], 'files' => [
        ['source_url' => 'http://www.chap.sch.ir/book.pdf', 'local_path' => 'docs/book/grade-01/book.pdf', 'downloaded' => false],
    ]];
    $importer = app(TextbookImporter::class);
    $importer->inventory([$record]);
    $importer->inventory([$record]);
    expect(DB::table('textbooks')->count())->toBe(1);
    expect(DB::table('textbooks')->whereNull('subject_id')->count())->toBe(1);
    $request = Request::create('/api/v1/admin/library');
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Admin, null, null));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(1);
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Student, '999999', '999999'));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(0);
    $subject = DB::table('subjects')->where('grade_id', DB::table('grades')->where('level', 1)->value('id'))->where('title', 'فارسی')->first();
    $importer->import([['official_code' => '123', 'edition' => '1405-1406', 'title' => 'کتاب آزمایشی', 'source_url' => 'https://example.test/book.pdf', 'published' => true, 'placements' => [['subject_id' => $subject->id]]]]);
    $importer->inventory([$record]);
    expect(DB::table('textbooks')->count())->toBe(1);
    expect((bool) DB::table('textbooks')->value('published'))->toBeTrue();
});

it('seeds the manifest once and keeps administrator grade edits', function (): void {
    $this->seed();
    $this->seed(IranTextbookSeeder::class);
    expect(DB::table('textbooks')->count())->toBeGreaterThanOrEqual(687);
    expect(DB::table('textbooks')->whereNull('subject_id')->count())->toBe(0);
    expect(DB::table('textbooks as b')->join('subjects as s', 's.id', '=', 'b.subject_id')->count())->toBe(DB::table('textbooks')->count());
    $book = DB::table('textbooks as b')->join('subjects as s', 's.id', '=', 'b.subject_id')->select('b.id as textbook_id', 's.grade_id')->first();
    $request = Request::create('/api/v1/admin/library', 'DELETE');
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Admin, null, null));
    app(LibraryController::class)->removeGrade($request, (int) $book->textbook_id, (int) $book->grade_id);
    $this->seed(IranTextbookSeeder::class);
    expect(DB::table('textbooks')->where('id', $book->textbook_id)->value('subject_id'))->toBeNull();
});

it('supports full administrator textbook CRUD with multiple books per subject', function (): void {
    $this->seed([IranSchoolCatalogSeeder::class, IranEducationStructureSeeder::class]);
    $grade = DB::table('grades')->where('level', 1)->first();
    $subject = DB::table('subjects')->where('grade_id', $grade->id)->first();
    $admin = new IdentityContext('1', Role::Admin, null, null);
    $controller = app(LibraryController::class);
    $payload = [
        'title' => 'کتاب آزمایشی اول',
        'official_code' => 'fixture-1',
        'edition' => '1405-1406',
        'source_url' => 'https://example.test/fixture-1.pdf',
        'storage_path' => null,
        'published' => false,
        'placements' => [['subject_id' => $subject->id, 'track_ids' => []]],
    ];
    $request = Request::create('/api/v1/admin/library', 'POST', $payload);
    $request->attributes->set(IdentityContext::class, $admin);
    $created = $controller->create($request);
    $bookId = (int) $created->getData()->id;

    $secondRequest = Request::create('/api/v1/admin/library', 'POST', [...$payload, 'title' => 'کتاب آزمایشی دوم', 'official_code' => 'fixture-2']);
    $secondRequest->attributes->set(IdentityContext::class, $admin);
    $controller->create($secondRequest);
    expect(DB::table('textbooks')->where('subject_id', $subject->id)->count())->toBe(2);

    $updateRequest = Request::create('/api/v1/admin/library/'.$bookId, 'PATCH', [...$payload, 'title' => 'کتاب ویرایش‌شده', 'published' => true]);
    $updateRequest->attributes->set(IdentityContext::class, $admin);
    $controller->update($updateRequest, $bookId);
    expect(DB::table('textbooks')->where('id', $bookId)->value('title'))->toBe('کتاب ویرایش‌شده')
        ->and((bool) DB::table('textbooks')->where('id', $bookId)->value('published'))->toBeTrue();

    $showRequest = Request::create('/api/v1/admin/library/'.$bookId);
    $showRequest->attributes->set(IdentityContext::class, $admin);
    expect($controller->show($showRequest, (string) $bookId)->getData()->placements)->toHaveCount(1);

    $deleteRequest = Request::create('/api/v1/admin/library/'.$bookId, 'DELETE');
    $deleteRequest->attributes->set(IdentityContext::class, $admin);
    $controller->destroy($deleteRequest, $bookId);
    expect(DB::table('textbooks')->where('id', $bookId)->exists())->toBeFalse()
        ->and(DB::table('textbooks')->where('id', $bookId)->exists())->toBeFalse();
});

it('streams a local textbook PDF from the persistent book directory', function (): void {
    $this->seed([IranSchoolCatalogSeeder::class, IranEducationStructureSeeder::class]);
    $subject = DB::table('subjects')->where('grade_id', DB::table('grades')->where('level', 1)->value('id'))->first();
    $relative = 'docs/book/fixtures/read-'.bin2hex(random_bytes(6)).'.pdf';
    $root = dirname(base_path()).'/docs/book';
    $path = $root.'/fixtures/'.basename($relative);
    mkdir(dirname($path), 0775, true);
    file_put_contents($path, "%PDF-1.4\nfixture\n%%EOF\n");
    $id = DB::table('textbooks')->insertGetId([
        'system_id' => DB::table('education_systems')->where('code', 'ir')->value('id'),
        'subject_id' => $subject->id,
        'official_code' => 'read-fixture',
        'edition' => '1405-1406',
        'title' => 'کتاب آزمایشی PDF',
        'source_url' => 'https://example.test/read-fixture.pdf',
        'storage_path' => $relative,
        'published' => true,
    ]);
    $request = Request::create('/api/v1/admin/library/'.$id.'/read');
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Admin, null, null));

    try {
        // HTTP route parameters are strings; keep this regression test aligned with
        // the value delivered by Laravel's router.
        $response = app(LibraryController::class)->read($request, (string) $id);
        expect($response)->toBeInstanceOf(BinaryFileResponse::class)
            ->and($response->getStatusCode())->toBe(200)
            ->and($response->headers->get('Content-Type'))->toContain('application/pdf')
            ->and($response->getFile()->isFile())->toBeTrue();
    } finally {
        @unlink($path);
        if (is_dir(dirname($path)) && dirname($path) !== $root) {
            @rmdir(dirname($path));
        }
    }
});

it('does not allow non-administrators to mutate textbook metadata', function (): void {
    $this->seed([IranSchoolCatalogSeeder::class, IranEducationStructureSeeder::class]);
    $grade = DB::table('grades')->where('level', 1)->first();
    $subject = DB::table('subjects')->where('grade_id', $grade->id)->first();
    $request = Request::create('/api/v1/manager/library', 'POST', [
        'title' => 'غیرمجاز',
        'official_code' => 'forbidden',
        'edition' => '1405-1406',
        'source_url' => 'https://example.test/forbidden.pdf',
        'placements' => [['subject_id' => $subject->id, 'track_ids' => []]],
    ]);
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Manager, '1', '1'));

    expect(fn () => app(LibraryController::class)->create($request))->toThrow(HttpException::class);
});

it('streams a local textbook PDF publicly without an authenticated session', function (): void {
    $this->seed([IranSchoolCatalogSeeder::class, IranEducationStructureSeeder::class]);
    $subject = DB::table('subjects')->where('grade_id', DB::table('grades')->where('level', 1)->value('id'))->first();
    $relative = 'docs/book/fixtures/public-read-'.bin2hex(random_bytes(6)).'.pdf';
    $root = dirname(base_path()).'/docs/book';
    $path = $root.'/fixtures/'.basename($relative);
    mkdir(dirname($path), 0775, true);
    file_put_contents($path, "%PDF-1.4\npublic-fixture\n%%EOF\n");
    $id = DB::table('textbooks')->insertGetId([
        'system_id' => DB::table('education_systems')->where('code', 'ir')->value('id'),
        'subject_id' => $subject->id,
        'official_code' => 'public-read-fixture',
        'edition' => '1405-1406',
        'title' => 'کتاب عمومی آزمایشی',
        'source_url' => 'https://example.test/public-read-fixture.pdf',
        'storage_path' => $relative,
        'published' => false,
    ]);

    try {
        $response = app(LibraryController::class)->publicRead((string) $id);
        expect($response)->toBeInstanceOf(BinaryFileResponse::class)
            ->and($response->getStatusCode())->toBe(200)
            ->and($response->headers->get('Content-Type'))->toContain('application/pdf')
            ->and($response->getFile()->isFile())->toBeTrue();
    } finally {
        @unlink($path);
        if (is_dir(dirname($path)) && dirname($path) !== $root) {
            @rmdir(dirname($path));
        }
    }
});
