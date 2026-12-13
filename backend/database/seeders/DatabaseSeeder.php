<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! DB::table('subscription_plans')->where('key', 'trial-v1')->exists()) {
            DB::table('subscription_plans')->insert(['key' => 'trial-v1', 'title' => 'آزمایشی', 'kind' => 'trial', 'max_classrooms' => 5, 'max_students_per_classroom' => 10, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->call(IranSchoolCatalogSeeder::class);
        $this->call(IranEducationStructureSeeder::class);
        $this->call(IranTextbookSeeder::class);
        $this->call(IranSkillCatalogSeeder::class);
        $this->call(IranOfficialQuestionBankManifestSeeder::class);
        $this->call(InitialSchoolsSeeder::class);
        $this->call(QuestionBankSeedSeeder::class);
        $this->call(QuestionBankDraftSeeder::class);
    }
}
