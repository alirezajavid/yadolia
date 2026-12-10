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
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->foreignUlid('actor_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('audit_logs')->whereNull('actor_id')->where('action', 'admin.password.reset')->update(['actor_id' => DB::raw('entity_id')]);
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->foreignUlid('actor_id')->nullable(false)->change();
        });
    }
};
