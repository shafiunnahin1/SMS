<?php

namespace Tests\Feature\Mobile;

use App\Models\{Batch, BatchTeacher, Homework, LearnerProfile, LessonPlan, Program, Student, Subject, SyllabusCoverage, SyllabusUnit, QbChapter, QbClassLevel, QbConcept, QbMedia, QbQuestion, QbQuestionType, QbResource, QbSubject, QbTopic, Teacher, User};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Storage;

// D278 / D280 RM.16: one platform curriculum with two classes (6 and 7) and an institution whose teacher and student are in class 6
trait MobileOfflineWorld
{
    protected array $qb = [];

    protected function platformContent(): void
    {
        Storage::fake('private');
        $writer = User::create(['institution_id' => null, 'name' => 'w', 'role' => 'content_writer', 'phone' => '01811111119', 'password' => 'Writer-pass-26', 'is_active' => true]);
        $c6 = QbClassLevel::create(['name_bn' => 'ষষ্ঠ', 'name_en' => 'Six'])->id;
        $c7 = QbClassLevel::create(['name_bn' => 'সপ্তম', 'name_en' => 'Seven'])->id;
        $type = QbQuestionType::create(['slug' => 'short', 'name_bn' => 'সংক্ষিপ্ত', 'name_en' => 'Short', 'family' => 'short'])->id;
        $s6 = QbSubject::create(['name_bn' => 'গণিত', 'name_en' => 'Maths']);
        $s6->classLevels()->attach($c6);
        $s7 = QbSubject::create(['name_bn' => 'বিজ্ঞান', 'name_en' => 'Science']);
        $s7->classLevels()->attach($c7);
        $ch6 = QbChapter::create(['qb_subject_id' => $s6->id, 'name_bn' => 'যোগ', 'name_en' => 'Addition']);
        $ch6->classLevels()->attach($c6);
        $ch6b = QbChapter::create(['qb_subject_id' => $s6->id, 'name_bn' => 'গুণ', 'name_en' => 'Times']);
        $ch6b->classLevels()->attach($c6);
        $ch7 = QbChapter::create(['qb_subject_id' => $s7->id, 'name_bn' => 'গতি', 'name_en' => 'Motion']);
        $ch7->classLevels()->attach($c7);
        $t6 = QbTopic::create(['qb_chapter_id' => $ch6->id, 'name_bn' => 'এক', 'name_en' => 'One'])->id;
        $t7 = QbTopic::create(['qb_chapter_id' => $ch7->id, 'name_bn' => 'বেগ', 'name_en' => 'Velocity'])->id;

        $question = function (int $class, int $subject, int $chapter, string $text, string $status = 'published') use ($type, $writer) {
            $q = QbQuestion::create(['qb_question_type_id' => $type, 'qb_subject_id' => $subject, 'qb_chapter_id' => $chapter, 'question_text' => $text,
                'answer_text' => "SECRET-ANSWER {$text}", 'explanation_text' => "SECRET-EXPLAIN {$text}", 'status' => $status, 'created_by' => $writer->id, 'published_at' => now()]);
            $q->occurrences()->create(['board' => 'ঢাকা', 'year' => 2024]);   // D382: students get board questions
            $q->classLevels()->attach($class);
            return $q->id;
        };
        $this->qb = [
            'c6' => $c6, 'c7' => $c7, 's6' => $s6->id, 'ch6' => $ch6->id, 'ch6b' => $ch6b->id, 'ch7' => $ch7->id,
            'q6' => $question($c6, $s6->id, $ch6->id, '2+2?'),
            'q6b' => $question($c6, $s6->id, $ch6b->id, '3x3?'),
            'q7' => $question($c7, $s7->id, $ch7->id, 'v = ?'),
            'qDraft' => $question($c6, $s6->id, $ch6->id, 'draft?', 'draft'),
            'k6' => QbConcept::create(['qb_topic_id' => $t6, 'title_bn' => 'যোগের ধারণা', 'body_text' => 'SECRET-BODY add', 'status' => 'published', 'created_by' => $writer->id])->id,
            'k7' => QbConcept::create(['qb_topic_id' => $t7, 'title_bn' => 'বেগের ধারণা', 'body_text' => 'SECRET-BODY speed', 'status' => 'published', 'created_by' => $writer->id])->id,
        ];
        Storage::disk('private')->put('platform/qb/book6.pdf', '%PDF-BOOK-SIX');
        Storage::disk('private')->put('platform/qb/page6.png', 'PNG-PREVIEW-SIX');
        $pdf = QbMedia::create(['path' => 'platform/qb/book6.pdf', 'mime' => 'application/pdf', 'size_bytes' => 13, 'uploaded_by' => $writer->id]);
        $page = QbMedia::create(['path' => 'platform/qb/page6.png', 'mime' => 'image/png', 'size_bytes' => 15, 'uploaded_by' => $writer->id]);
        $r6 = QbResource::create(['kind' => 'book', 'title_bn' => 'যোগের বই', 'qb_chapter_id' => $ch6->id, 'qb_media_id' => $pdf->id, 'page_count' => 40,
            'status' => 'published', 'created_by' => $writer->id]);
        $r6->previews()->attach($page->id);
        $this->qb['r6'] = $r6->id;
        $this->qb['r7'] = QbResource::create(['kind' => 'pdf', 'title_bn' => 'গতির পিডিএফ', 'qb_subject_id' => $s7->id, 'qb_media_id' => $pdf->id,
            'status' => 'published', 'created_by' => $writer->id])->id;
    }

    /** an institution: a class-6 program, its batch taught by `teacher`, a class-6 student (own profile), and other roles */
    protected function school(string $slug): array
    {
        $i = $this->makeInstitution($slug);
        $w = ['i' => $i];
        foreach (['teacher', 'teacher2', 'student', 'parent', 'accountant', 'admin'] as $name) {
            $role = $name === 'teacher2' ? 'teacher' : $name;
            $w[$name] = $this->user($i, $role, ['must_change_password' => false, 'email' => "{$name}@{$slug}.test"]);
        }
        Tenancy::as($i, function () use (&$w) {
            $w['t1'] = Teacher::create(['user_id' => $w['teacher']->id, 'employee_id' => 'T1']);
            $w['t2'] = Teacher::create(['user_id' => $w['teacher2']->id, 'employee_id' => 'T2']);       // no batch: no class
            $w['program'] = Program::create(['name' => 'Class 6', 'qb_class_level_id' => $this->qb['c6']]);
            $w['batch'] = Batch::create(['program_id' => $w['program']->id, 'name' => 'A', 'teacher_id' => $w['t1']->id]);
            LearnerProfile::create(['user_id' => $w['student']->id, 'qb_class_level_id' => $this->qb['c6']]);
        });
        return $w;
    }

    /** D278 part 2: the institution's own items - homework, syllabus units, lesson plans - for `teacher` (math in batch A) and
     *  `student` (enrolled in batch A); another program's homework and teacher2's plan are not theirs */
    protected function ownContent(array &$w): void
    {
        Storage::disk('private')->put('homework/hw1.pdf', '%PDF-HOMEWORK');
        Tenancy::as($w['i'], function () use (&$w) {
            $s = Student::create(['student_id' => 'S1', 'guardian_phone' => '01711111111', 'user_id' => $w['student']->id]);
            app(EnrollmentService::class)->enroll($s, $w['batch']);
            $w['math'] = Subject::create(['program_id' => $w['program']->id, 'name' => 'Math']);
            $w['science'] = Subject::create(['program_id' => $w['program']->id, 'name' => 'Science']);
            Subject::create(['program_id' => $w['program']->id, 'name' => 'Art']);                     // no units: not offered
            BatchTeacher::create(['batch_id' => $w['batch']->id, 'teacher_id' => $w['t1']->id, 'subject_id' => $w['math']->id]);
            $ch = SyllabusUnit::create(['program_id' => $w['program']->id, 'subject_id' => $w['math']->id, 'title' => 'Fractions']);
            $lesson = SyllabusUnit::create(['program_id' => $w['program']->id, 'subject_id' => $w['math']->id, 'parent_id' => $ch->id, 'title' => 'Halves']);
            SyllabusUnit::create(['program_id' => $w['program']->id, 'subject_id' => $w['math']->id, 'title' => 'Decimals']);
            SyllabusUnit::create(['program_id' => $w['program']->id, 'subject_id' => $w['science']->id, 'title' => 'Plants']);
            SyllabusCoverage::create(['batch_id' => $w['batch']->id, 'unit_id' => $lesson->id, 'teacher_id' => $w['t1']->id, 'covered_on' => now()->toDateString()]);
            $w['plan1'] = LessonPlan::create(['batch_id' => $w['batch']->id, 'subject_id' => $w['math']->id, 'teacher_id' => $w['t1']->id, 'unit_id' => $lesson->id,
                'planned_date' => now()->toDateString(), 'objective' => 'Halves of a cake', 'status' => 'planned'])->id;
            $w['plan2'] = LessonPlan::create(['batch_id' => $w['batch']->id, 'subject_id' => $w['math']->id, 'teacher_id' => $w['t2']->id,
                'planned_date' => now()->toDateString(), 'objective' => 'Not mine', 'status' => 'planned'])->id;
            $w['hw1'] = Homework::create(['teacher_id' => $w['t1']->id, 'program_id' => $w['program']->id, 'subject_id' => $w['math']->id, 'title' => 'Page 12',
                'description' => 'Do sums 1-5', 'file_path' => 'homework/hw1.pdf'])->id;
            $other = Program::create(['name' => 'Class 9']);
            $otherSubject = Subject::create(['program_id' => $other->id, 'name' => 'Physics']);
            $w['hw2'] = Homework::create(['teacher_id' => $w['t2']->id, 'program_id' => $other->id, 'subject_id' => $otherSubject->id, 'title' => 'Not for class 6'])->id;
        });
    }

    /** each user signs in on their own phone; $phone picks a second phone of the same user */
    protected function tokenOf(array $w, string $name, int $phone = 1): string
    {
        return $this->phoneToken($w['i'], "{$name}@{$w['i']->slug}.test", self::uuidFor("{$w['i']->slug}:{$name}:{$phone}"));
    }

    protected static function uuidFor(string $seed): string
    {
        $h = md5($seed);
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-8' . substr($h, 17, 3) . '-' . substr($h, 20, 12);
    }
}
