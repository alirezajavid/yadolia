<?php

declare(strict_types=1);

use App\Modules\Library\Application\TextbookImporter;
use App\Modules\Library\Http\LibraryController;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Database\Seeders\IranTextbookSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('seeds the education hierarchy and imports shared textbook editions without duplicates', function (): void {
    $this->seed();
    expect(DB::table('education_stages')->count())->toBe(3);
    expect(DB::table('education_branches')->count())->toBe(3);
    expect(DB::table('education_tracks')->count())->toBe(4);
    $record = ['official_code' => 'fixture', 'edition' => '1405', 'title' => 'کتاب آزمایشی', 'source_url' => 'https://example.test/book.pdf', 'published' => true, 'placements' => [
        ['grade' => 1, 'subject' => 'فارسی'],
        ['grade' => 2, 'subject' => 'فارسی'],
    ]];
    $importer = app(TextbookImporter::class);
    $importer->import([$record]);
    $importer->import([$record]);
    expect(DB::table('textbooks')->count())->toBe(1);
    expect(DB::table('textbook_subjects')->count())->toBe(2);
    $request = Request::create('/api/v1/admin/library');
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Admin, null, null));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(2);
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Student, '999999', '999999'));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(0);
});

it('imports the official source inventory as unpublished and preserves reviewed publication', function (): void {
    $this->seed();
    $record = ['id' => '123', 'title' => 'کتاب آزمایشی', 'year' => 'سال تحصیلی: 1405-1406', 'grades' => ['01', '10'], 'files' => [
        ['source_url' => 'http://www.chap.sch.ir/book.pdf', 'local_path' => 'docs/book/grade-01/book.pdf', 'downloaded' => false],
    ]];
    $importer = app(TextbookImporter::class);
    $importer->inventory([$record]);
    $importer->inventory([$record]);
    expect(DB::table('textbooks')->count())->toBe(1);
    expect(DB::table('textbook_subjects')->count())->toBe(0);
    $request = Request::create('/api/v1/admin/library');
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Admin, null, null));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(1);
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Student, '999999', '999999'));
    expect(app(LibraryController::class)->index($request)->getData()->total)->toBe(0);
    $importer->import([['official_code' => '123', 'edition' => '1405-1406', 'title' => 'کتاب آزمایشی', 'source_url' => 'https://example.test/book.pdf', 'published' => true, 'placements' => [['grade' => 1, 'subject' => 'فارسی']]]]);
    $importer->inventory([$record]);
    expect(DB::table('textbooks')->count())->toBe(1);
    expect((bool) DB::table('textbooks')->value('published'))->toBeTrue();
});

it('seeds the manifest once and keeps administrator grade edits', function (): void {
    $this->seed();
    $this->seed(IranTextbookSeeder::class);
    expect(DB::table('textbooks')->count())->toBe(687);
    $book = DB::table('textbook_subjects as bs')->join('subjects as s', 's.id', '=', 'bs.subject_id')->select('bs.textbook_id', 's.grade_id')->first();
    $request = Request::create('/api/v1/admin/library', 'DELETE');
    $request->attributes->set(IdentityContext::class, new IdentityContext('1', Role::Admin, null, null));
    app(LibraryController::class)->removeGrade($request, (int) $book->textbook_id, (int) $book->grade_id);
    $this->seed(IranTextbookSeeder::class);
    expect(DB::table('textbook_subjects')->where('textbook_id', $book->textbook_id)->whereIn('subject_id', DB::table('subjects')->where('grade_id', $book->grade_id)->select('id'))->exists())->toBeFalse();
});
