<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class QuestionBankSeedSeeder extends Seeder
{
    private const SYSTEM_CODE = 'ir';

    private const CURRICULUM_TITLE = 'کتاب‌های درسی و نمونه‌سؤال‌های پایه اول و دوم';

    /**
     * These questions are a small, curated seed extracted from the five
     * attached worksheets. The source key in concept_key keeps re-seeding
     * idempotent while still leaving the question/version model immutable.
     */
    private const QUESTIONS = [
        [
            'key' => 'pdf-1623563466-science-q001',
            'grade' => 'پایه اول ابتدایی',
            'subject' => 'علوم تجربی',
            'skill' => 'شناخت نور، سایه و ویژگی‌های مواد',
            'skill_code' => 'seed.grade1.science.light-and-materials',
            'kind' => 'multiple_choice',
            'prompt' => ['text' => 'کدام گزینه برای ایجاد سایه لازم است؟', 'options' => [
                ['id' => 'a', 'text' => 'نور و یک جسم کدر'],
                ['id' => 'b', 'text' => 'فقط آب'],
                ['id' => 'c', 'text' => 'فقط صدا'],
            ]],
            'answer_spec' => ['optionIds' => ['a']],
            'explanation' => 'سایه وقتی شکل می‌گیرد که جسمی جلوی مسیر نور قرار بگیرد.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563466-science-q002',
            'grade' => 'پایه اول ابتدایی',
            'subject' => 'علوم تجربی',
            'skill' => 'شناخت شناوری و فرورفتن اجسام',
            'skill_code' => 'seed.grade1.science.floating-and-sinking',
            'kind' => 'true_false',
            'prompt' => ['text' => 'هر چیزی که در آب بیفتد حتماً روی آب شناور می‌ماند.'],
            'answer_spec' => ['value' => false],
            'explanation' => 'بعضی اجسام در آب فرو می‌روند و بعضی اجسام روی آب می‌مانند.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563466-science-q003',
            'grade' => 'پایه اول ابتدایی',
            'subject' => 'علوم تجربی',
            'skill' => 'شناخت حواس پنج‌گانه',
            'skill_code' => 'seed.grade1.science.senses',
            'kind' => 'multiple_choice',
            'prompt' => ['text' => 'برای شنیدن صدای زنگ از کدام حس بیشتر استفاده می‌کنیم؟', 'options' => [
                ['id' => 'a', 'text' => 'شنوایی'],
                ['id' => 'b', 'text' => 'بینایی'],
                ['id' => 'c', 'text' => 'چشایی'],
            ]],
            'answer_spec' => ['optionIds' => ['a']],
            'explanation' => 'گوش اندام حس شنوایی است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563466-science-q004',
            'grade' => 'پایه اول ابتدایی',
            'subject' => 'علوم تجربی',
            'skill' => 'مراقبت از بدن و تندرستی',
            'skill_code' => 'seed.grade1.science.health',
            'kind' => 'fill_in_blank',
            'prompt' => ['text' => 'برای سالم ماندن باید هر روز ... داشته باشیم.'],
            'answer_spec' => ['text' => 'ورزش'],
            'explanation' => 'ورزش منظم یکی از راه‌های مراقبت از بدن است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563467-bc0100-persian-q001',
            'grade' => 'پایه اول ابتدایی',
            'subject' => 'فارسی',
            'skill' => 'تشخیص واژه و جانور در تصویر و متن',
            'skill_code' => 'seed.grade1.persian.word-recognition',
            'kind' => 'multiple_choice',
            'prompt' => ['text' => 'کدام واژه نام یک جانور است؟', 'options' => [
                ['id' => 'a', 'text' => 'شیر'],
                ['id' => 'b', 'text' => 'مداد'],
                ['id' => 'c', 'text' => 'دوچرخه'],
            ]],
            'answer_spec' => ['optionIds' => ['a']],
            'explanation' => 'شیر نام یک جانور است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563467-bc0100-persian-q002',
            'grade' => 'پایه اول ابتدایی',
            'subject' => 'فارسی',
            'skill' => 'شناخت نشانه آغاز واژه',
            'skill_code' => 'seed.grade1.persian.initial-sounds',
            'kind' => 'fill_in_blank',
            'prompt' => ['text' => 'واژه «کتاب» با نشانه ... آغاز می‌شود.'],
            'answer_spec' => ['text' => 'ک'],
            'explanation' => 'نخستین نشانه در واژه کتاب «ک» است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563467-bc0100-persian-q003',
            'grade' => 'پایه اول ابتدایی',
            'subject' => 'فارسی',
            'skill' => 'تشخیص جمله و نشانه پایان آن',
            'skill_code' => 'seed.grade1.persian.sentences',
            'kind' => 'true_false',
            'prompt' => ['text' => 'جمله خبری معمولاً با نقطه پایان می‌یابد.'],
            'answer_spec' => ['value' => true],
            'explanation' => 'نقطه یکی از نشانه‌های پایان جمله خبری است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563467-bc3454-persian-q001',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'فارسی',
            'skill' => 'ساخت واژه با پیشوند بی',
            'skill_code' => 'seed.grade2.persian.prefix-bi',
            'kind' => 'multiple_choice',
            'prompt' => ['text' => 'کدام واژه با افزودن «بی» ساخته شده است؟', 'options' => [
                ['id' => 'a', 'text' => 'بی‌نظم'],
                ['id' => 'b', 'text' => 'عسل'],
                ['id' => 'c', 'text' => 'میکروب'],
            ]],
            'answer_spec' => ['optionIds' => ['a']],
            'explanation' => '«بی‌نظم» از «بی» و «نظم» ساخته شده است.',
            'difficulty' => 2,
        ],
        [
            'key' => 'pdf-1623563467-bc3454-persian-q002',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'فارسی',
            'skill' => 'کاربرد واژه‌های هم‌خانواده و جمع',
            'skill_code' => 'seed.grade2.persian.vocabulary',
            'kind' => 'fill_in_blank',
            'prompt' => ['text' => 'جمع واژه «پرنده» ... است.'],
            'answer_spec' => ['text' => 'پرندگان'],
            'explanation' => '«پرندگان» شکل جمع واژه «پرنده» است.',
            'difficulty' => 2,
        ],
        [
            'key' => 'pdf-1623563467-bc3454-persian-q003',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'فارسی',
            'skill' => 'درک واژگان درس و کامل‌کردن جمله',
            'skill_code' => 'seed.grade2.persian.sentence-completion',
            'kind' => 'fill_in_blank',
            'prompt' => ['text' => 'زنبور عسل، ... تولید می‌کند.'],
            'answer_spec' => ['text' => 'عسل'],
            'explanation' => 'زنبور عسل از جانوران تولیدکننده عسل است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563468-4cac6-hadyeh-q001',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'هدیه‌های آسمان',
            'skill' => 'آداب نماز و قنوت',
            'skill_code' => 'seed.grade2.hadyeh.prayer',
            'kind' => 'multiple_choice',
            'prompt' => ['text' => 'قنوت در کدام رکعت نماز صبح خوانده می‌شود؟', 'options' => [
                ['id' => 'a', 'text' => 'رکعت اول'],
                ['id' => 'b', 'text' => 'رکعت دوم'],
                ['id' => 'c', 'text' => 'بعد از سلام'],
            ]],
            'answer_spec' => ['optionIds' => ['b']],
            'explanation' => 'در نماز صبح قنوت در رکعت دوم، پیش از رکوع خوانده می‌شود.',
            'difficulty' => 2,
        ],
        [
            'key' => 'pdf-1623563468-4cac6-hadyeh-q002',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'هدیه‌های آسمان',
            'skill' => 'شناخت امامان شیعه',
            'skill_code' => 'seed.grade2.hadyeh.imams',
            'kind' => 'multiple_choice',
            'prompt' => ['text' => 'امام حسن مجتبی (ع) چندمین امام شیعیان است؟', 'options' => [
                ['id' => 'a', 'text' => 'امام اول'],
                ['id' => 'b', 'text' => 'امام دوم'],
                ['id' => 'c', 'text' => 'امام سوم'],
            ]],
            'answer_spec' => ['optionIds' => ['b']],
            'explanation' => 'امام حسن مجتبی (ع) دومین امام شیعیان است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563468-4cac6-hadyeh-q003',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'هدیه‌های آسمان',
            'skill' => 'شناخت نمازهای روزانه',
            'skill_code' => 'seed.grade2.hadyeh.daily-prayers',
            'kind' => 'true_false',
            'prompt' => ['text' => 'نماز صبح دو رکعت است.'],
            'answer_spec' => ['value' => true],
            'explanation' => 'نماز صبح دو رکعت دارد.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563468-4cac6-hadyeh-q004',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'هدیه‌های آسمان',
            'skill' => 'آداب شکرگزاری',
            'skill_code' => 'seed.grade2.hadyeh.gratitude',
            'kind' => 'fill_in_blank',
            'prompt' => ['text' => 'پس از نوشیدن آب می‌گوییم: ...'],
            'answer_spec' => ['text' => 'الحمدلله'],
            'explanation' => 'گفتن الحمدلله پس از نوشیدن آب نمونه‌ای از شکرگزاری است.',
            'difficulty' => 1,
        ],
        [
            'key' => 'pdf-1623563468-4e803-hadyeh-q001',
            'grade' => 'پایه دوم ابتدایی',
            'subject' => 'هدیه‌های آسمان',
            'skill' => 'خویشاوندی پیامبر و اهل‌بیت',
            'skill_code' => 'seed.grade2.hadyeh.ahl-al-bayt',
            'kind' => 'multiple_choice',
            'prompt' => ['text' => 'حضرت محمد (ص) نسبت به امام حسن و امام حسین (ع) چه نسبتی داشتند؟', 'options' => [
                ['id' => 'a', 'text' => 'پدربزرگ'],
                ['id' => 'b', 'text' => 'برادر'],
                ['id' => 'c', 'text' => 'عمو'],
            ]],
            'answer_spec' => ['optionIds' => ['a']],
            'explanation' => 'امام حسن و امام حسین (ع) نوه‌های پیامبر اکرم (ص) هستند.',
            'difficulty' => 1,
        ],
    ];

    public function run(): void
    {
        $ownerUserId = DB::table('users')->orderBy('id')->value('id');
        if ($ownerUserId === null) {
            return;
        }

        DB::transaction(function () use ($ownerUserId): void {
            $systemId = $this->systemId();
            $curriculumId = $this->curriculumId($systemId);
            $skills = [];

            foreach (self::QUESTIONS as $question) {
                $skills[$question['skill_code']] ??= $this->skillVersion($systemId, $curriculumId, $question);
            }

            foreach (self::QUESTIONS as $question) {
                $this->seedQuestion($ownerUserId, $skills[$question['skill_code']], $question);
            }
        });
    }

    private function systemId(): string
    {
        $system = DB::table('education_systems')->where('code', self::SYSTEM_CODE)->first();
        if ($system !== null) {
            return (string) $system->id;
        }

        return (string) DB::table('education_systems')->insertGetId([
            'code' => self::SYSTEM_CODE,
            'title' => 'ایران',
            'locale' => 'fa',
        ]);
    }

    private function curriculumId(string $systemId): string
    {
        $curriculum = DB::table('curriculum_versions')->where('system_id', $systemId)->where('title', self::CURRICULUM_TITLE)->first();
        if ($curriculum !== null) {
            if ($curriculum->published_at === null) {
                DB::table('curriculum_versions')->where('id', $curriculum->id)->update(['published_at' => now()]);
            }

            return (string) $curriculum->id;
        }

        return (string) DB::table('curriculum_versions')->insertGetId([
            'system_id' => $systemId,
            'version' => (int) DB::table('curriculum_versions')->where('system_id', $systemId)->max('version') + 1,
            'title' => self::CURRICULUM_TITLE,
            'published_at' => now(),
        ]);
    }

    private function skillVersion(string $systemId, string $curriculumId, array $question): string
    {
        $subjectId = $this->subjectId($question);
        $skill = DB::table('skills')->where('system_id', $systemId)->where('subject_id', $subjectId)->where('stable_code', $question['skill_code'])->first();
        $skillId = $skill?->id ?? DB::table('skills')->insertGetId([
            'system_id' => $systemId,
            'subject_id' => $subjectId,
            'stable_code' => $question['skill_code'],
        ]);
        $version = DB::table('skill_versions')->where('skill_id', $skillId)->where('version', 1)->first();
        $skillVersionId = $version?->id ?? DB::table('skill_versions')->insertGetId([
            'skill_id' => $skillId,
            'version' => 1,
            'title' => $question['skill'],
            'definition' => 'محتوای استخراج‌شده از نمونه‌سؤال‌های پیوست برای '.$question['grade'].'، درس '.$question['subject'],
            'expected_time_ms' => 45000,
        ]);

        $gradeId = $this->node($curriculumId, null, 'grade', $question['grade']);
        $subjectId = $this->node($curriculumId, $gradeId, 'subject', $question['subject']);
        $topicId = $this->node($curriculumId, $subjectId, 'topic', 'مفاهیم نمونه‌سؤال‌های پیوست');
        $this->node($curriculumId, $topicId, 'skill', $question['skill'], (string) $skillVersionId);

        return (string) $skillVersionId;
    }

    private function node(string $curriculumId, ?string $parentId, string $kind, string $title, ?string $skillVersionId = null): string
    {
        $node = DB::table('curriculum_nodes')->where('version_id', $curriculumId)->where('parent_id', $parentId)->where('kind', $kind)->where('title', $title)->first();
        if ($node !== null) {
            return (string) $node->id;
        }

        return (string) DB::table('curriculum_nodes')->insertGetId([
            'version_id' => $curriculumId,
            'parent_id' => $parentId,
            'kind' => $kind,
            'title' => $title,
            'position' => 0,
            'skill_version_id' => $skillVersionId,
        ]);
    }

    private function seedQuestion(string|int $ownerUserId, string $skillVersionId, array $question): void
    {
        $exists = DB::table('question_versions')->where('concept_key', $question['key'])->exists();
        if ($exists) {
            return;
        }

        $questionId = DB::table('questions')->insertGetId([
            'owner_school_id' => null,
            'owner_user_id' => $ownerUserId,
            'system_id' => DB::table('education_systems')->where('code', self::SYSTEM_CODE)->value('id'),
            'subject_id' => $this->subjectId($question),
            'scope' => 'global',
            'kind' => $question['kind'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $versionId = DB::table('question_versions')->insertGetId([
            'question_id' => $questionId,
            'version' => 1,
            'prompt_json' => json_encode($question['prompt'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'answer_spec_json' => json_encode($question['answer_spec'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'explanation' => $question['explanation'],
            'difficulty' => $question['difficulty'],
            'expected_time_ms' => 45000,
            'concept_key' => $question['key'],
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('question_version_skills')->insert([
            'question_version_id' => $versionId,
            'skill_version_id' => $skillVersionId,
            'weight_bp' => 10000,
        ]);
    }

    private function subjectId(array $question): int
    {
        $id = DB::table('subjects as s')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->where('g.title', $question['grade'])
            ->where('s.title', $question['subject'])
            ->value('s.id');
        abort_unless($id !== null, 422, 'درس سیدر سؤال در کاتالوگ پیدا نشد.');

        return (int) $id;
    }
}
