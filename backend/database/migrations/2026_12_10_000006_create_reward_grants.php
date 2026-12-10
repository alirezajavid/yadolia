<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_grants', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('school_id')->constrained('schools');
            $t->ulid('student_id');
            $t->ulid('assignment_id');
            $t->foreignUlid('stage_id')->constrained('game_stages');
            $t->ulid('session_id');
            $t->unsignedSmallInteger('stars');
            $t->unsignedSmallInteger('coins');
            $t->unsignedSmallInteger('policy_version');
            $t->timestamp('created_at');
            $t->unique(['school_id', 'student_id', 'assignment_id', 'stage_id'], 'reward_stage_once');
            $t->foreign(['school_id', 'assignment_id', 'student_id'], 'reward_recipient_fk')->references(['school_id', 'assignment_id', 'student_id'])->on('game_recipients');
            $t->foreign(['school_id', 'session_id'], 'reward_session_fk')->references(['school_id', 'id'])->on('game_sessions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_grants');
    }
};
