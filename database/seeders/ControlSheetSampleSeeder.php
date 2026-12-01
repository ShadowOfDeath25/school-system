<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\SeatNumber;
use App\Models\SecretNumber;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use App\Models\StudentSecretAssignment;
use App\Models\Subject;
use App\Models\SubjectType;
use Illuminate\Database\Seeder;

class ControlSheetSampleSeeder extends Seeder
{
    public function run(): void
    {
        $academicYear = AcademicYear::activeCached()?->name ?? '2026/2025';
        $gradeNumber = 5;
        $language = 'عربي';
        $level = 'ابتدائي';

        $subjectType = SubjectType::firstOrCreate(['name' => 'مادة اساسية'])->name;
        $gradeModel = Grade::where('grade', $gradeNumber)->firstOrFail();

        $subjectsSpec = [
            [
                'name' => 'اللغة العربية',
                'min_marks' => 100,
                'max_marks' => 200,
                'added_to_total' => true,
                'semester' => 'طوال العام',
                'use_monthly_median' => false,
                'components' => [
                    ['id' => 'file_first_semester', 'name' => 'ملف - الأول', 'marks' => 40, 'is_final_exam' => false, 'is_monthly_exam' => false],
                    ['id' => 'final_first_semester', 'name' => 'امتحان - الأول', 'marks' => 60, 'is_final_exam' => true, 'is_monthly_exam' => false],
                    ['id' => 'file_second_semester', 'name' => 'ملف - الثاني', 'marks' => 40, 'is_final_exam' => false, 'is_monthly_exam' => false],
                    ['id' => 'final_second_semester', 'name' => 'امتحان - الثاني', 'marks' => 60, 'is_final_exam' => true, 'is_monthly_exam' => false],
                ],
            ],
            [
                'name' => 'الرياضيات',
                'min_marks' => 50,
                'max_marks' => 100,
                'added_to_total' => true,
                'semester' => 'طوال العام',
                'use_monthly_median' => true,
                'components' => [
                    ['id' => 'monthly_october_first_semester', 'name' => 'شهري اكتوبر', 'marks' => 10, 'is_final_exam' => false, 'is_monthly_exam' => true],
                    ['id' => 'monthly_november_first_semester', 'name' => 'شهري نوفمبر', 'marks' => 10, 'is_final_exam' => false, 'is_monthly_exam' => true],
                    ['id' => 'final_first_semester', 'name' => 'امتحان - الأول', 'marks' => 40, 'is_final_exam' => true, 'is_monthly_exam' => false],
                    ['id' => 'monthly_march_second_semester', 'name' => 'شهري مارس', 'marks' => 10, 'is_final_exam' => false, 'is_monthly_exam' => true],
                    ['id' => 'monthly_april_second_semester', 'name' => 'شهري ابريل', 'marks' => 10, 'is_final_exam' => false, 'is_monthly_exam' => true],
                    ['id' => 'final_second_semester', 'name' => 'امتحان - الثاني', 'marks' => 40, 'is_final_exam' => true, 'is_monthly_exam' => false],
                ],
            ],
            [
                'name' => 'العلوم',
                'min_marks' => 50,
                'max_marks' => 100,
                'added_to_total' => true,
                'semester' => 'الأول',
                'use_monthly_median' => false,
                'components' => [
                    ['id' => 'file', 'name' => 'ملف', 'marks' => 40, 'is_final_exam' => false, 'is_monthly_exam' => false],
                    ['id' => 'final', 'name' => 'امتحان', 'marks' => 60, 'is_final_exam' => true, 'is_monthly_exam' => false],
                ],
            ],
            [
                'name' => 'التربية الدينية',
                'min_marks' => 100,
                'max_marks' => 200,
                'added_to_total' => false,
                'semester' => 'طوال العام',
                'use_monthly_median' => false,
                'components' => [
                    ['id' => 'file_first_semester', 'name' => 'ملف - الأول', 'marks' => 40, 'is_final_exam' => false, 'is_monthly_exam' => false],
                    ['id' => 'final_first_semester', 'name' => 'امتحان - الأول', 'marks' => 60, 'is_final_exam' => true, 'is_monthly_exam' => false],
                    ['id' => 'file_second_semester', 'name' => 'ملف - الثاني', 'marks' => 40, 'is_final_exam' => false, 'is_monthly_exam' => false],
                    ['id' => 'final_second_semester', 'name' => 'امتحان - الثاني', 'marks' => 60, 'is_final_exam' => true, 'is_monthly_exam' => false],
                ],
            ],
        ];

        $gradeSubjects = [];
        foreach ($subjectsSpec as $spec) {
            $subject = Subject::firstOrCreate(
                ['name' => $spec['name'], 'language' => $language],
                ['type' => $subjectType]
            );

            $gradeSubjects[$spec['name']] = GradeSubject::updateOrCreate(
                [
                    'subject_id' => $subject->id,
                    'grade_id' => $gradeModel->id,
                    'language' => $language,
                ],
                [
                    'min_marks' => $spec['min_marks'],
                    'max_marks' => $spec['max_marks'],
                    'added_to_total' => $spec['added_to_total'],
                    'added_to_report' => true,
                    'semester' => $spec['semester'],
                    'components' => $spec['components'],
                    'use_monthly_median' => $spec['use_monthly_median'],
                ]
            );
        }

        $classroom = Classroom::where('grade', $gradeNumber)
            ->where('language', $language)
            ->where('academic_year', $academicYear)
            ->firstOrFail();

        $students = Student::where('classroom_id', $classroom->id)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->orderBy('id')
            ->get();

        $seatConfig = SeatNumber::firstOrCreate(
            [
                'grade' => $gradeNumber,
                'language' => $language,
                'academic_year' => $academicYear,
            ],
            [
                'level' => $level,
                'starts_at' => 5001,
                'ends_at' => 5100,
            ]
        );

        $secretS1Config = SecretNumber::firstOrCreate(
            [
                'grade' => $gradeNumber,
                'language' => $language,
                'academic_year' => $academicYear,
                'semester' => 'الأول',
            ],
            [
                'level' => $level,
                'group_number' => '1',
                'group_capacity' => '50',
                'starts_at' => '7001',
                'ends_at' => '7100',
            ]
        );

        $secretS2Config = SecretNumber::firstOrCreate(
            [
                'grade' => $gradeNumber,
                'language' => $language,
                'academic_year' => $academicYear,
                'semester' => 'الثاني',
            ],
            [
                'level' => $level,
                'group_number' => '1',
                'group_capacity' => '50',
                'starts_at' => '8001',
                'ends_at' => '8100',
            ]
        );

        // Assign seat & secret numbers to all except the last 2 students (to demonstrate reg_number fallback)
        $assignCount = max(0, $students->count() - 2);
        foreach ($students->take($assignCount) as $idx => $student) {
            StudentSeatAssignment::updateOrCreate(
                ['student_id' => $student->id, 'academic_year' => $academicYear],
                ['seat_number_id' => $seatConfig->id, 'assigned_number' => 5001 + $idx]
            );

            StudentSecretAssignment::updateOrCreate(
                ['student_id' => $student->id, 'academic_year' => $academicYear, 'semester' => 'الأول'],
                ['secret_number_id' => $secretS1Config->id, 'assigned_number' => 7001 + $idx]
            );

            StudentSecretAssignment::updateOrCreate(
                ['student_id' => $student->id, 'academic_year' => $academicYear, 'semester' => 'الثاني'],
                ['secret_number_id' => $secretS2Config->id, 'assigned_number' => 8001 + $idx]
            );
        }

        // Seed 2 existing marks on the first 2 students so conflict resolution can be tested directly
        $arabicGS = $gradeSubjects['اللغة العربية'];
        if ($students->count() >= 2) {
            Marks::updateOrCreate(
                [
                    'student_id' => $students[0]->id,
                    'grade_subject_id' => $arabicGS->id,
                    'component_id' => 'file_first_semester',
                    'semester' => 'الأول',
                    'academic_year' => $academicYear,
                    'round' => 'first',
                ],
                ['marks' => 35.0]
            );

            Marks::updateOrCreate(
                [
                    'student_id' => $students[1]->id,
                    'grade_subject_id' => $arabicGS->id,
                    'component_id' => 'final_first_semester',
                    'semester' => 'الأول',
                    'academic_year' => $academicYear,
                    'round' => 'first',
                ],
                ['marks' => 50.0]
            );
        }
    }
}
