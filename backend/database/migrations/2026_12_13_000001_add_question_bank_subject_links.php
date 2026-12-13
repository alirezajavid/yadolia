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
        // The consolidated baseline migration already contains these columns,
        // but existing installations may have been created before that
        // consolidation. Keep this migration additive and safe for both cases.
        if (Schema::hasTable('skills') && ! Schema::hasColumn('skills', 'subject_id')) {
            Schema::table('skills', function (Blueprint $table): void {
                $table->foreignId('subject_id')->nullable()->after('system_id')->constrained('subjects');
            });
        }

        if (Schema::hasTable('questions') && ! Schema::hasColumn('questions', 'subject_id')) {
            Schema::table('questions', function (Blueprint $table): void {
                $table->foreignId('subject_id')->nullable()->constrained('subjects');
            });
        }

        if (Schema::hasTable('questions') && ! Schema::hasColumn('questions', 'system_id')) {
            Schema::table('questions', function (Blueprint $table): void {
                $table->foreignId('system_id')->nullable()->constrained('education_systems');
            });
        }

        // Recover the subject for records created by the previous question-bank
        // implementation whenever its curriculum skill tree is available.
        // The update joins below are intentionally MySQL-specific; SQLite test
        // databases already receive the columns from the consolidated baseline.
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('skills', 'subject_id')) {
            DB::statement(<<<'SQL'
                UPDATE skills AS s
                INNER JOIN skill_versions AS sv ON sv.skill_id = s.id
                INNER JOIN curriculum_nodes AS skill_node
                    ON skill_node.skill_version_id = sv.id
                    AND skill_node.kind = 'skill'
                INNER JOIN curriculum_nodes AS topic_node ON topic_node.id = skill_node.parent_id
                INNER JOIN curriculum_nodes AS subject_node
                    ON subject_node.id = topic_node.parent_id
                    AND subject_node.kind = 'subject'
                INNER JOIN subjects AS subject ON subject.title = subject_node.title
                INNER JOIN grades AS grade ON grade.id = subject.grade_id
                INNER JOIN curriculum_nodes AS grade_node
                    ON grade_node.id = subject_node.parent_id
                    AND grade_node.kind = 'grade'
                    AND grade_node.title = grade.title
                INNER JOIN curriculum_versions AS curriculum
                    ON curriculum.id = skill_node.version_id
                    AND curriculum.system_id = s.system_id
                SET s.subject_id = subject.id
                WHERE s.subject_id IS NULL
            SQL);
        }

        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('questions', 'subject_id')) {
            DB::statement(<<<'SQL'
                UPDATE questions AS q
                INNER JOIN question_version_skills AS qvs ON qvs.question_version_id = (
                    SELECT MIN(qv.id)
                    FROM question_versions AS qv
                    WHERE qv.question_id = q.id
                )
                INNER JOIN skill_versions AS sv ON sv.id = qvs.skill_version_id
                INNER JOIN skills AS s ON s.id = sv.skill_id
                SET q.system_id = COALESCE(q.system_id, s.system_id),
                    q.subject_id = COALESCE(q.subject_id, s.subject_id)
                WHERE (q.system_id IS NULL OR q.subject_id IS NULL)
                    AND s.subject_id IS NOT NULL
            SQL);
        }
    }

    public function down(): void
    {
        // This compatibility migration may be a no-op on installations that
        // already received the consolidated baseline columns. Keep rollback
        // non-destructive rather than removing those baseline columns.
    }
};
