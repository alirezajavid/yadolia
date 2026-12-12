<?php

declare(strict_types=1);

use App\Modules\Library\Application\TextbookImporter;
use App\Modules\Library\Http\LibraryController;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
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
