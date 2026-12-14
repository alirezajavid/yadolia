<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('question_version_sources')) {
            return;
        }

        $hasSourceUrlHash = Schema::hasColumn('question_version_sources', 'source_url_hash');
        if (! $hasSourceUrlHash) {
            Schema::table('question_version_sources', function (Blueprint $table): void {
                $table->char('source_url_hash', 64)->nullable();
            });

            $indexes = collect(Schema::getIndexes('question_version_sources'));
            if ($indexes->contains(fn (array $index): bool => $index['name'] === 'question_version_source_unique')) {
                if (! $indexes->contains(fn (array $index): bool => $index['name'] === 'question_version_sources_question_version_id_index')) {
                    Schema::table('question_version_sources', function (Blueprint $table): void {
                        $table->index('question_version_id', 'question_version_sources_question_version_id_index');
                    });
                }

                Schema::table('question_version_sources', function (Blueprint $table): void {
                    $table->dropUnique('question_version_source_unique');
                });
            }
        }

        DB::table('question_version_sources')
            ->select(['id', 'source_url'])
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('question_version_sources')
                        ->where('id', $row->id)
                        ->update(['source_url_hash' => hash('sha256', (string) $row->source_url)]);
                }
            });

        $indexes = collect(Schema::getIndexes('question_version_sources'));
        if (! $indexes->contains(fn (array $index): bool => $index['name'] === 'question_version_source_unique')) {
            Schema::table('question_version_sources', function (Blueprint $table): void {
                $table->unique(['question_version_id', 'source_url_hash'], 'question_version_source_unique');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('question_version_sources')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('question_version_sources'));
        if ($indexes->contains(fn (array $index): bool => $index['name'] === 'question_version_source_unique')) {
            Schema::table('question_version_sources', function (Blueprint $table): void {
                $table->dropUnique('question_version_source_unique');
            });
        }

        if (Schema::hasColumn('question_version_sources', 'source_url_hash')) {
            Schema::table('question_version_sources', function (Blueprint $table): void {
                $table->dropColumn('source_url_hash');
            });
        }
    }
};
