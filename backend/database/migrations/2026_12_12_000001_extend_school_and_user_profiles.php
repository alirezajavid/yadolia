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
        Schema::table('users', function (Blueprint $table): void {
            $table->string('first_name', 60)->nullable();
            $table->string('last_name', 60)->nullable();
            $table->string('national_id', 10)->nullable()->unique();
            $table->string('mobile', 11)->nullable();
            $table->boolean('manager_candidate')->default(false);
        });
        Schema::table('schools', function (Blueprint $table): void {
            $table->string('address', 500)->nullable();
        });
        Schema::create('school_grades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools');
            $table->foreignId('grade_id')->constrained('grades');
            $table->unique(['school_id', 'grade_id']);
        });
        // Existing schools have not declared their full grade range yet.
        // Leave those ranges unset until the administrator configures them.
        DB::table('users')->whereIn('id', DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
            ->where('r.role', 'manager')->where('m.active', true)->select('m.user_id'))->update(['manager_candidate' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('school_grades');
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropColumn('address');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['national_id']);
            $table->dropColumn(['first_name', 'last_name', 'national_id', 'mobile', 'manager_candidate']);
        });
    }
};
