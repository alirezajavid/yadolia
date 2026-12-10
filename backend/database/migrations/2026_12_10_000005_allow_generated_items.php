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
        Schema::table('game_session_items', function (Blueprint $t): void {
            $t->ulid('question_version_id')->nullable()->change();
            $t->string('variant_key', 160)->nullable();
            $t->index(['school_id', 'concept_key'], 'item_concept_idx');
        });
    }

    public function down(): void
    {
        // Generated evidence cannot be downgraded losslessly to bank-only rows.
        if (DB::table('game_session_items')->whereNull('question_version_id')->exists()) {
            throw new RuntimeException('Generated items exist; restore only from a reviewed backup.');
        }
        Schema::table('game_session_items', function (Blueprint $t): void {
            $t->dropIndex('item_concept_idx');
            $t->dropColumn('variant_key');
            $t->ulid('question_version_id')->nullable(false)->change();
        });
    }
};
