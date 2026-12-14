<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_version_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_version_id')->constrained('question_versions')->cascadeOnDelete();
            $table->string('source_kind', 40)->default('textbook');
            $table->string('source_url', 2048);
            $table->char('source_url_hash', 64);
            $table->json('source_pages')->nullable();
            $table->string('source_title', 240)->nullable();
            $table->string('review_status', 30)->default('draft');
            $table->string('reviewer', 120)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['question_version_id', 'source_url_hash'], 'question_version_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_version_sources');
    }
};
