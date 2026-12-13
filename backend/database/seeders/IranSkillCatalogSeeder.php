<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds grade-scoped learning skills from the Ministry of Education's
 * official "objectives and content map" guides. The stable code is derived
 * from the catalog subject id, so running the seeder again is idempotent and
 * does not create a second skill for the same lesson.
 */
final class IranSkillCatalogSeeder extends Seeder
{
    private const PRIMARY_SOURCE = 'https://www.roshd.ir/Portals/15/PDF/ebtedaee%20.pdf';

    private const LOWER_SOURCE = 'https://www.roshd.ir/Portals/15/PDF/mottevassete%20awal.pdf';

    private const UPPER_SOURCE = 'https://www.roshd.ir/Portals/15/PDF/mottevassete%20dowom.pdf';

    public function run(): void
    {
        DB::transaction(function (): void {
            $system = DB::table('education_systems')->where('code', 'ir')->first();
            if ($system === null) {
                return;
            }

            $curriculumVersion = $this->version((string) $system->id);
            foreach (DB::table('subjects')->join('grades', 'grades.id', '=', 'subjects.grade_id')->orderBy('grades.level')->orderBy('subjects.id')->get(['subjects.id', 'subjects.title', 'grades.level', 'grades.title as grade_title']) as $subject) {
                $source = $this->source((int) $subject->level);
                $gradeNode = $this->node((string) $curriculumVersion->id, null, 'grade', (string) $subject->grade_title, (int) $subject->level);
                $subjectNode = $this->node((string) $curriculumVersion->id, $gradeNode, 'subject', (string) $subject->title, 0);
                $topicNode = $this->node((string) $curriculumVersion->id, $subjectNode, 'topic', 'محورهای مهارتی درس', 0);

                foreach ($this->skillsFor((string) $subject->title) as $position => $title) {
                    $stableCode = sprintf('ir.grade.%d.subject.%d.core.%d', $subject->level, $subject->id, $position + 1);
                    DB::table('skills')->updateOrInsert(
                        ['system_id' => $system->id, 'subject_id' => $subject->id, 'stable_code' => $stableCode],
                        ['system_id' => $system->id, 'subject_id' => $subject->id, 'stable_code' => $stableCode]
                    );
                    $skillId = DB::table('skills')->where('system_id', $system->id)->where('subject_id', $subject->id)->where('stable_code', $stableCode)->value('id');
                    DB::table('skill_versions')->updateOrInsert(
                        ['skill_id' => $skillId, 'version' => 1],
                        [
                            'skill_id' => $skillId,
                            'version' => 1,
                            'title' => $title,
                            'definition' => 'محور مهارتی درس '.$subject->title.' در '.$subject->grade_title.'؛ منبع رسمی: '.$source,
                            'expected_time_ms' => null,
                        ]
                    );
                    $skillVersionId = DB::table('skill_versions')->where('skill_id', $skillId)->orderByDesc('version')->value('id');
                    $this->node((string) $curriculumVersion->id, $topicNode, 'skill', $title, (int) $position, (string) $skillVersionId);
                }
            }

            DB::table('curriculum_versions')->where('id', $curriculumVersion->id)->whereNull('published_at')->update(['published_at' => now()]);
        });
    }

    private function version(string $systemId): object
    {
        $title = 'نقشه محتوایی مهارت‌های درسی ایران — منابع رسمی رشد';
        $existing = DB::table('curriculum_versions')->where('system_id', $systemId)->where('title', $title)->first();
        if ($existing !== null) {
            return $existing;
        }

        $number = (int) DB::table('curriculum_versions')->where('system_id', $systemId)->max('version') + 1;
        $id = DB::table('curriculum_versions')->insertGetId(['system_id' => $systemId, 'version' => $number, 'title' => $title]);

        return DB::table('curriculum_versions')->where('id', $id)->first();
    }

    private function node(string $versionId, ?string $parentId, string $kind, string $title, int $position, ?string $skillVersionId = null): string
    {
        $query = DB::table('curriculum_nodes')->where('version_id', $versionId)->where('kind', $kind)->where('title', $title);
        $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
        if ($skillVersionId !== null) {
            $query->where('skill_version_id', $skillVersionId);
        }
        $existing = $query->first();
        if ($existing !== null) {
            return (string) $existing->id;
        }

        return (string) DB::table('curriculum_nodes')->insertGetId([
            'version_id' => $versionId,
            'parent_id' => $parentId,
            'kind' => $kind,
            'title' => $title,
            'position' => $position,
            'skill_version_id' => $skillVersionId,
        ]);
    }

    private function source(int $level): string
    {
        return $level <= 6 ? self::PRIMARY_SOURCE : ($level <= 9 ? self::LOWER_SOURCE : self::UPPER_SOURCE);
    }

    /** @return list<string> */
    private function skillsFor(string $subject): array
    {
        $sets = [
            'math' => ['درک عدد، کمیت و رابطه', 'حل مسئله و استدلال ریاضی', 'الگو، هندسه و اندازه‌گیری', 'توضیح و ارائه راه‌حل ریاضی'],
            'science' => ['مشاهده و پرسشگری علمی', 'اندازه‌گیری و ثبت یافته‌ها', 'طراحی و اجرای کاوش یا آزمایش', 'تفسیر شواهد و مراقبت از محیط‌زیست'],
            'persian' => ['گوش‌دادن و فهم پیام', 'خواندن روان و درک متن', 'درست‌نویسی و املا', 'نوشتن، بازنویسی و گزارش‌دادن', 'گفت‌وگو و ارائه نظر'],
            'quran' => ['روان‌خوانی و شمرده‌خوانی قرآن', 'درک واژه‌ها و پیام‌های قرآنی', 'حفظ و بازخوانی گزیده‌های قرآنی', 'گفت‌وگو درباره پیام و عمل به آن'],
            'religion' => ['شناخت مفاهیم و ارزش‌های دینی', 'گفت‌وگو و استدلال اخلاقی', 'کاربست ارزش‌ها در زندگی روزمره', 'خودارزیابی و تصمیم‌گیری مسئولانه'],
            'art' => ['مشاهده و دریافت زیبایی‌شناختی', 'کار با ابزار و مواد هنری', 'خلق و ارائه اثر هنری', 'گفت‌وگو و نقد محترمانه آثار'],
            'physical' => ['الگوهای پایه حرکت و بازی', 'تقویت آمادگی جسمانی', 'رعایت سلامت و ایمنی در فعالیت بدنی', 'همکاری، نوبت و قوانین بازی'],
            'social' => ['شناخت محیط، جامعه و هویت ایرانی', 'جست‌وجو و سازمان‌دهی اطلاعات', 'خواندن نقشه و تحلیل شواهد', 'مشارکت و مسئولیت‌پذیری اجتماعی'],
            'language' => ['درک پیام شنیداری و دیداری', 'گفت‌وگوی کاربردی', 'خواندن و فهم متن', 'نوشتن و تولید پیام'],
            'technology' => ['تعریف مسئله و طراحی راه‌حل', 'کار ایمن با ابزار و فناوری', 'ساخت، آزمون و اصلاح محصول', 'همکاری و ارائه فرایند کار'],
            'thinking' => ['پرسشگری و مشاهده دقیق', 'استدلال و حل مسئله', 'تفکر نقاد و ارزیابی شواهد', 'ایده‌پردازی و گفت‌وگوی سازنده'],
            'defense' => ['شناخت مسئولیت فردی و اجتماعی', 'آمادگی و ایمنی در موقعیت‌ها', 'تصمیم‌گیری و حل مسئله', 'همکاری و تاب‌آوری'],
            'default' => ['شناخت مفاهیم کلیدی درس', 'به‌کارگیری دانش در فعالیت', 'تحلیل و حل مسئله', 'ارائه، خودارزیابی و بهبود'],
        ];

        if (str_contains($subject, 'ریاضی') || str_contains($subject, 'هندسه') || str_contains($subject, 'حسابان') || str_contains($subject, 'آمار')) {
            return $sets['math'];
        }
        if (str_contains($subject, 'علوم') || str_contains($subject, 'فیزیک') || str_contains($subject, 'شیمی') || str_contains($subject, 'زیست') || str_contains($subject, 'آزمایشگاه')) {
            return $sets['science'];
        }
        if (str_contains($subject, 'فارسی') || str_contains($subject, 'نگارش') || str_contains($subject, 'علوم و فنون')) {
            return $sets['persian'];
        }
        if (str_contains($subject, 'قرآن')) {
            return $sets['quran'];
        }
        if (str_contains($subject, 'دین') || str_contains($subject, 'هدیه') || str_contains($subject, 'پیام‌های') || str_contains($subject, 'تعلیمات') || str_contains($subject, 'اخلاق') || str_contains($subject, 'احکام') || str_contains($subject, 'اصول و عقاید')) {
            return $sets['religion'];
        }
        if (str_contains($subject, 'هنر') || str_contains($subject, 'فرهنگ')) {
            return $sets['art'];
        }
        if (str_contains($subject, 'تربیت بدنی')) {
            return $sets['physical'];
        }
        if (str_contains($subject, 'مطالعات') || str_contains($subject, 'تاریخ') || str_contains($subject, 'جغرافیا') || str_contains($subject, 'جامعه') || str_contains($subject, 'اقتصاد') || str_contains($subject, 'هویت') || str_contains($subject, 'محیط زیست')) {
            return $sets['social'];
        }
        if (str_contains($subject, 'انگلیسی') || str_contains($subject, 'عربی')) {
            return $sets['language'];
        }
        if (str_contains($subject, 'فناوری') || str_contains($subject, 'کارگاه') || str_contains($subject, 'الزامات محیط کار') || str_contains($subject, 'دانش فنی')) {
            return $sets['technology'];
        }
        if (str_contains($subject, 'تفکر') || str_contains($subject, 'فلسفه') || str_contains($subject, 'منطق') || str_contains($subject, 'روان‌شناسی')) {
            return $sets['thinking'];
        }
        if (str_contains($subject, 'دفاعی')) {
            return $sets['defense'];
        }

        return $sets['default'];
    }
}
