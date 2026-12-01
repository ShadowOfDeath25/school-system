<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PromotionTestSeeder extends Seeder
{
    public function run(): void
    {
        $year = '2026/2025';
        $lang = 'عربي';

        Student::where('nid', 'like', 'SEED%')->delete();
        DB::table('parents')->where('nid', 'like', 'SEEDF%')->delete();
        DB::table('marks')->where('academic_year', $year)->delete();
        DB::table('exams')->where('academic_year', $year)->delete();
        DB::table('grade_subject')->where('language', $lang)->delete();

        $academicYear = AcademicYear::firstOrCreate(
            ['name' => $year],
            ['active' => true]
        );

        $grade3 = Grade::firstOrCreate(['grade' => 3], ['name' => 'الاول الابتدائي']);
        $grade11 = Grade::firstOrCreate(['grade' => 11], ['name' => 'الثالث الاعدادي']);

        $allSubjectNames = ['اللغة العربية', 'الرياضيات', 'العلوم', 'الدراسات الاجتماعية', 'التربية الفنية', 'الحاسب الآلي'];
        $subjects = [];
        foreach ($allSubjectNames as $name) {
            $subjects[$name] = Subject::firstOrCreate(
                ['name' => $name, 'language' => $lang],
                ['type' => 'عام']
            );
        }

        $subjectSemesters = [
            'اللغة العربية'      => 'طوال العام',
            'الرياضيات'          => 'طوال العام',
            'العلوم'             => 'الأول',
            'الدراسات الاجتماعية' => 'الأول',
            'التربية الفنية'     => 'الثاني',
            'الحاسب الآلي'       => 'الثاني',
        ];

        $semesterConfig = [
            'الأول'       => ['min_marks' => 25, 'max_marks' => 50],
            'الثاني'      => ['min_marks' => 20, 'max_marks' => 40],
            'طوال العام'  => ['min_marks' => 25, 'max_marks' => 50],
        ];

        $gradeSubjectIds = [];
        foreach ([3 => $grade3, 11 => $grade11] as $gNum => $grade) {
            foreach ($subjectSemesters as $name => $semester) {
                $cfg = $semesterConfig[$semester];
                $gsId = DB::table('grade_subject')->insertGetId([
                    'subject_id' => $subjects[$name]->id,
                    'grade_id' => $grade->id,
                    'language' => $lang,
                    'min_marks' => $cfg['min_marks'],
                    'max_marks' => $cfg['max_marks'],
                    'added_to_total' => true,
                    'added_to_report' => true,
                    'semester' => $semester,
                    'components' => $semester === 'طوال العام'
                        ? json_encode([
                            ['id' => 'first_final', 'name' => 'الامتحان النهائي الفصل الأول', 'marks' => $cfg['max_marks'] / 2, 'is_final_exam' => true],
                            ['id' => 'second_final', 'name' => 'الامتحان النهائي الفصل الثاني', 'marks' => $cfg['max_marks'] / 2, 'is_final_exam' => true],
                          ])
                        : json_encode([['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => $cfg['max_marks'], 'is_final_exam' => true]]),
                ]);
                $gradeSubjectIds[$gNum][$name] = $gsId;
            }
        }

        $examIds = [];
        foreach ($gradeSubjectIds as $gNum => $subjectMap) {
            foreach ($subjectMap as $name => $gsId) {
                $gsSemester = $subjectSemesters[$name];
                $cfg = $semesterConfig[$gsSemester];
                $examSemesters = $gsSemester === 'طوال العام' ? ['الأول', 'الثاني'] : [$gsSemester];
                $examIds[$gNum][$name] = [];
                foreach ($examSemesters as $examSemester) {
                    $componentId = $gsSemester === 'طوال العام'
                        ? ($examSemester === 'الأول' ? 'first_final' : 'second_final')
                        : 'final';
                    $examId = DB::table('exams')->insertGetId([
                        'grade_subject_id' => $gsId,
                        'component_id' => $componentId,
                        'academic_year' => $year,
                        'name' => 'الامتحان النهائي ' . ($gsSemester === 'طوال العام' ? $examSemester : ''),
                        'date' => $examSemester === 'الأول' ? '2026-05-01 09:00:00' : '2026-01-15 09:00:00',
                        'type' => 'امتحان',
                        'marks' => $cfg['max_marks'] / ($gsSemester === 'طوال العام' ? 2 : 1),
                        'language' => $lang,
                        'semester' => $examSemester,
                        'duration_in_hours' => 2,
                    ]);
                    $examIds[$gNum][$name][$examSemester] = $examId;
                }
            }
        }

        $classroom3 = Classroom::firstOrCreate(
            ['grade' => 3, 'language' => $lang, 'academic_year' => $year, 'class_number' => 99],
            [
                'level' => 'ابتدائي',
                'name' => '99/1 ابتدائي',
                'max_capacity' => 30,
            ]
        );
        $classroom11 = Classroom::firstOrCreate(
            ['grade' => 11, 'language' => $lang, 'academic_year' => $year, 'class_number' => 99],
            [
                'level' => 'اعدادي',
                'name' => '99/3 اعدادي',
                'max_capacity' => 30,
            ]
        );

        $studentData = [
            ['name' => 'أحمد محمد', 'marks' => ['اللغة العربية' => 45, 'الرياضيات' => 40, 'العلوم' => 38, 'الدراسات الاجتماعية' => 35], 'expected' => 'passed'],
            ['name' => 'محمد إبراهيم', 'marks' => ['اللغة العربية' => 35, 'الرياضيات' => 30, 'العلوم' => 28, 'الدراسات الاجتماعية' => 25], 'expected' => 'passed'],
            ['name' => 'يوسف أحمد', 'marks' => ['اللغة العربية' => 20, 'الرياضيات' => 30, 'العلوم' => 35, 'الدراسات الاجتماعية' => 28], 'expected' => 'دور_ثاني'],
            ['name' => 'علي محمود', 'marks' => ['اللغة العربية' => 18, 'الرياضيات' => 22, 'العلوم' => 30, 'الدراسات الاجتماعية' => 30], 'expected' => 'دور_ثاني'],
            ['name' => 'حسين علي', 'marks' => ['اللغة العربية' => 15, 'الرياضيات' => 12, 'العلوم' => 20, 'الدراسات الاجتماعية' => 30], 'status' => 'باقي', 'expected' => 'repeat'],
            ['name' => 'محمود خالد', 'marks' => ['اللغة العربية' => 10, 'الرياضيات' => 8, 'العلوم' => 15, 'الدراسات الاجتماعية' => 12], 'status' => 'باقي', 'expected' => 'repeat'],
            ['name' => 'سيد عبدالرحمن', 'marks' => null, 'withdrawn' => true, 'expected' => 'excluded'],
            ['name' => 'عبدالرحمن سعيد', 'marks' => ['اللغة العربية' => 30, 'الرياضيات' => 28, 'العلوم' => 32, 'الدراسات الاجتماعية' => 25], 'status' => 'متخرج', 'expected' => 'excluded'],
            ['name' => 'كريم حسين', 'marks' => null, 'expected' => 'incomplete'],
            ['name' => 'عبدالله خالد', 'marks' => ['اللغة العربية' => 45, 'الرياضيات' => 40, 'العلوم' => 38, 'الدراسات الاجتماعية' => 35], 'grade' => 11, 'expected' => 'graduated'],
            ['name' => 'إبراهيم محمود', 'marks' => ['اللغة العربية' => 35, 'الرياضيات' => 30, 'العلوم' => 28, 'الدراسات الاجتماعية' => 25], 'grade' => 11, 'expected' => 'graduated'],
            ['name' => 'فاطمة علي', 'gender' => 'female', 'marks' => ['اللغة العربية' => 42, 'الرياضيات' => 38, 'العلوم' => 36, 'الدراسات الاجتماعية' => 33], 'expected' => 'passed'],
            ['name' => 'مريم أحمد', 'gender' => 'female', 'marks' => ['اللغة العربية' => 14, 'الرياضيات' => 10, 'العلوم' => 18, 'الدراسات الاجتماعية' => 15], 'status' => 'باقي', 'expected' => 'repeat'],
            ['name' => 'نورة سعيد', 'gender' => 'female', 'marks' => ['اللغة العربية' => 22, 'الرياضيات' => 20, 'العلوم' => 32, 'الدراسات الاجتماعية' => 26], 'expected' => 'دور_ثاني'],
            ['name' => 'عائشة أحمد', 'gender' => 'female', 'marks' => ['اللغة العربية' => 40, 'الرياضيات' => 36, 'العلوم' => 34, 'الدراسات الاجتماعية' => 30], 'grade' => 11, 'expected' => 'graduated'],
            ['name' => 'رقية سعيد', 'gender' => 'female', 'marks' => null, 'withdrawn' => true, 'expected' => 'excluded'],
            ['name' => 'زينب حسين', 'gender' => 'female', 'marks' => ['اللغة العربية' => 38, 'الرياضيات' => 35, 'العلوم' => 32, 'الدراسات الاجتماعية' => 28], 'expected' => 'passed'],
        ];

        foreach ($studentData as $data) {
            $isGrade11 = ($data['grade'] ?? 3) === 11;
            $classroom = $isGrade11 ? $classroom11 : $classroom3;
            $gNum = $isGrade11 ? 11 : 3;

            $parts = explode(' ', $data['name'], 2);
            $firstName = $parts[0];
            $fatherName = $parts[1] ?? 'محمد';

            $father = DB::table('parents')->where('name', $fatherName)->where('gender', 'male')->first();
            if (! $father) {
                $fatherId = DB::table('parents')->insertGetId([
                    'name' => $fatherName,
                    'gender' => 'male',
                    'phone_number' => '01' . random_int(100000000, 999999999),
                    'job' => 'موظف',
                    'edu' => 'جامعي',
                    'nid' => 'SEEDF' . str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT),
                ]);
            } else {
                $fatherId = $father->id;
            }

            $student = Student::create([
                'name_in_arabic' => $firstName,
                'name_in_english' => $firstName,
                'nid' => 'SEED' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                'birth_date' => '2015-01-01',
                'birth_address' => 'القاهرة',
                'gender' => $data['gender'] ?? 'male',
                'religion' => 'مسلم',
                'nationality' => 'مصري',
                'language' => $lang,
                'level' => $isGrade11 ? 'اعدادي' : 'ابتدائي',
                'grade' => $data['grade'] ?? 3,
                'classroom_id' => ($data['withdrawn'] ?? false) ? null : $classroom->id,
                'withdrawn' => $data['withdrawn'] ?? false,
                'status' => $data['status'] ?? 'نشط',
                'guardian_id' => $fatherId,
            ]);

            DB::table('parent_student')->insert([
                'student_id' => $student->id,
                'parent_id' => $fatherId,
            ]);

            if ($data['marks']) {
                $allMarks = array_merge($data['marks'], ['التربية الفنية' => 33, 'الحاسب الآلي' => 28]);
                foreach ($subjectSemesters as $subjName => $gsSemester) {
                    $markValue = $allMarks[$subjName] ?? null;
                    if ($markValue === null) continue;
                    $examSemesters = $gsSemester === 'طوال العام' ? ['الأول', 'الثاني'] : [$gsSemester];
                    foreach ($examSemesters as $examSemester) {
                        $componentId = $gsSemester === 'طوال العام'
                            ? ($examSemester === 'الأول' ? 'first_final' : 'second_final')
                            : 'final';
                        $semesterMark = $gsSemester === 'طوال العام' ? $markValue / 2 : $markValue;
                        DB::table('marks')->insert([
                            'student_id' => $student->id,
                            'grade_subject_id' => $gradeSubjectIds[$gNum][$subjName],
                            'exam_id' => $examIds[$gNum][$subjName][$examSemester],
                            'marks' => $semesterMark,
                            'component_id' => $componentId,
                            'semester' => $examSemester,
                            'academic_year' => $year,
                            'round' => 'first',
                        ]);
                    }
                }
            }
        }

        $this->command->info('PromotionTestSeeder: 17 students seeded across all promotion cases (11 male, 6 female).');
    }
}
