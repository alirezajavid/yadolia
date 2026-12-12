<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class IranEducationStructureSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $system = DB::table('education_systems')->where('code', 'ir')->value('id');
            foreach (['primary' => ['ابتدایی', 1, 6], 'lower-secondary' => ['متوسطه اول', 7, 9], 'upper-secondary' => ['متوسطه دوم', 10, 12]] as $code => [$title, $first, $last]) {
                DB::table('education_stages')->updateOrInsert(['system_id' => $system, 'code' => $code], ['title' => $title]);
                $stage = DB::table('education_stages')->where('system_id', $system)->where('code', $code)->value('id');
                DB::table('grades')->whereBetween('level', [$first, $last])->whereNull('stage_id')->update(['stage_id' => $stage]);
                if ($code !== 'upper-secondary') {
                    continue;
                }
                foreach (['theoretical' => 'نظری', 'technical' => 'فنی و حرفه‌ای', 'vocational' => 'کاردانش'] as $branchCode => $branchTitle) {
                    DB::table('education_branches')->updateOrInsert(['stage_id' => $stage, 'code' => $branchCode], ['title' => $branchTitle]);
                    $branch = DB::table('education_branches')->where('stage_id', $stage)->where('code', $branchCode)->value('id');
                    $groups = $branchCode === 'theoretical' ? ['general' => 'نظری'] : ['industry' => 'صنعت', 'services' => 'خدمات', 'agriculture' => 'کشاورزی', 'art' => 'هنر'];
                    foreach ($groups as $groupCode => $groupTitle) {
                        DB::table('education_groups')->updateOrInsert(['branch_id' => $branch, 'code' => $groupCode], ['title' => $groupTitle]);
                    }
                    if ($branchCode === 'theoretical') {
                        $group = DB::table('education_groups')->where('branch_id', $branch)->where('code', 'general')->value('id');
                        foreach (['math' => 'ریاضی و فیزیک', 'science' => 'علوم تجربی', 'humanities' => 'ادبیات و علوم انسانی', 'islamic' => 'علوم و معارف اسلامی'] as $trackCode => $trackTitle) {
                            DB::table('education_tracks')->updateOrInsert(['group_id' => $group, 'code' => $trackCode], ['title' => $trackTitle]);
                        }
                    }
                }
            }
        });
    }
}
