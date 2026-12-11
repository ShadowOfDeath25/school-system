<?php

namespace App\Http\Controllers;

use App\Http\Requests\Student\Reports\GenerateSeatTicketsRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamHall;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SeatTicketsController extends Controller
{
    public function generate(GenerateSeatTicketsRequest $request): JsonResponse|BinaryFileResponse
    {
        $filters = $request->filters();
        $sorting = $filters['sorting'] ?? null;
        $semester = $filters['semester'];

        $examHalls = ExamHall::with('classroom:id,name')
            ->where('academic_year', $filters['academicYear'])
            ->orderBy('number')
            ->get();

        $query = StudentSeatAssignment::query()
            ->where('academic_year', $filters['academicYear'])
            ->where('semester', $semester)
            ->with('student.classroom');

        $allAssignments = $query->get()
            ->filter(fn ($a) => $a->student)
            ->filter(fn ($a) => !$filters['level'] || $a->student->level === $filters['level'])
            ->filter(fn ($a) => !$filters['grade'] || $a->student->grade === $filters['grade'])
            ->filter(fn ($a) => !$filters['language'] || $a->student->language === $filters['language'])
            ->filter(fn ($a) => !$filters['classroomId'] || $a->student->classroom_id === $filters['classroomId'])
            ->when($sorting, fn ($collection) => $collection
                ->sortBy([
                    fn ($a) => $sorting === 'maleFirst' ? ($a->student->gender === 'male' ? 0 : 1)
                        : ($sorting === 'femaleFirst' ? ($a->student->gender === 'female' ? 0 : 1) : 0),
                    fn ($a) => $a->student->full_name,
                    fn ($a) => $a->assigned_number,
                ])
            )
            ->sortBy('assigned_number')  // Sort flat by seat number
            ->values();

        // Check for missing seat assignments
        $missingSeatsCount = $this->countMissingSeats($filters, $semester);

        // Calculate hall assignments (positional mapping)
        $hallMappings = $this->mapStudentsToHalls($allAssignments, $examHalls);

        // Fetch timetable data for the filtered group
        $timetableData = $this->getTimetableData($filters, $semester);

        // Fetch school info (from academic year or settings)
        $schoolName = $this->getSchoolName();

        $viewData = [
            'students' => $allAssignments,
            'hallMappings' => $hallMappings,
            'timetable' => $timetableData,
            'academicYear' => $filters['academicYear'],
            'semester' => $semester,
            'schoolName' => $schoolName,
            'missingSeatsCount' => $missingSeatsCount,
        ];

        // Check for missing seats and return warning
        if ($missingSeatsCount > 0) {
            if (!$request->query('force')) {
                return response()->json([
                    'warning' => true,
                    'missingSeatsCount' => $missingSeatsCount,
                    'message' => "عدد الطلاب بدون أرقام جلوس: {$missingSeatsCount}",
                ], 422);
            }
        }

        // Generate PDF
        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        Pdf::view('reports.seat_tickets', $viewData)
            ->format('a4')
            ->orientation(Orientation::Portrait)
            ->paperSize(210, 297, 'mm')  // A4 dimensions
            ->margins(5, 5, 5, 5)
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    /**
     * Count students in the filtered group without seat assignments
     */
    private function countMissingSeats(array $filters, string $semester): int
    {
        // Get all students matching the filters
        $query = StudentSeatAssignment::query()
            ->where('academic_year', $filters['academicYear'])
            ->where('semester', $semester)
            ->with('student');

        $assignedStudentIds = $query->get()
            ->filter(fn ($a) => $a->student)
            ->filter(fn ($a) => !$filters['level'] || $a->student->level === $filters['level'])
            ->filter(fn ($a) => !$filters['grade'] || $a->student->grade === $filters['grade'])
            ->filter(fn ($a) => !$filters['language'] || $a->student->language === $filters['language'])
            ->filter(fn ($a) => !$filters['classroomId'] || $a->student->classroom_id === $filters['classroomId'])
            ->pluck('student_id')
            ->toArray();

        // Count total students in filtered classrooms
        $classroomQuery = Classroom::query()
            ->where('academic_year', $filters['academicYear']);

        if ($filters['level']) {
            $classroomQuery->where('level', $filters['level']);
        }
        if ($filters['grade']) {
            $classroomQuery->where('grade', $filters['grade']);
        }
        if ($filters['language']) {
            $classroomQuery->where('language', $filters['language']);
        }
        if ($filters['classroomId']) {
            $classroomQuery->where('id', $filters['classroomId']);
        }

        $classrooms = $classroomQuery->get();
        $totalStudents = Student::whereIn('classroom_id', $classrooms->pluck('id'))
            ->where('withdrawn', false)
            ->where('transferred_out', false)
            ->count();

        return $totalStudents - count($assignedStudentIds);
    }

    /**
     * Map students to exam halls positionally
     */
    private function mapStudentsToHalls($allAssignments, $examHalls): array
    {
        $mappings = [];
        $offset = 0;

        foreach ($examHalls as $hall) {
            $hallStudents = $allAssignments->slice($offset, $hall->capacity);

            if ($hallStudents->isNotEmpty()) {
                $mappings[$hall->number] = [
                    'hall_number' => $hall->number,
                    'classroom_name' => $hall->classroom->name,
                    'students' => $hallStudents->values()->toArray(),
                ];
            }

            $offset += $hall->capacity;
        }

        return $mappings;
    }

    /**
     * Fetch timetable data for display on ticket back
     */
    private function getTimetableData(array $filters, string $semester): array
    {
        // Get a sample grade from the filtered students to fetch its timetable
        $sampleAssignment = StudentSeatAssignment::where('academic_year', $filters['academicYear'])
            ->where('semester', $semester)
            ->with('student')
            ->first();

        if (!$sampleAssignment || !$sampleAssignment->student) {
            return [];
        }

        $studentGrade = $sampleAssignment->student->grade;
        $language = $filters['language'] ?? $sampleAssignment->student->language ?? 'عربي';

        $exams = Exam::with(['gradeSubject.subject', 'gradeSubject.grade'])
            ->where('academic_year', $filters['academicYear'])
            ->where('language', $language)
            ->where('semester', $semester)
            ->whereHas('gradeSubject.grade', fn ($q) => $q->where('grade', $studentGrade))
            ->get()
            ->filter(fn (Exam $exam) => $exam->component && ($exam->component['is_final_exam'] ?? false))
            ->sortBy('date')
            ->values();

        return $exams->map(fn (Exam $exam, $idx) => [
            'index' => $idx + 1,
            'subject_name' => $exam->gradeSubject->subject->name,
            'date' => $exam->date,
            'day' => match (Carbon::parse($exam->date)->format('l')) {
                'Sunday' => 'الأحد',
                'Monday' => 'الاثنين',
                'Tuesday' => 'الثلاثاء',
                'Wednesday' => 'الأربعاء',
                'Thursday' => 'الخميس',
                'Friday' => 'الجمعة',
                'Saturday' => 'السبت',
                default => Carbon::parse($exam->date)->format('l'),
            },
            'time' => Carbon::parse($exam->date)->format('H:i'),
            'duration' => (float) $exam->duration_in_hours,
            'marks' => $exam->marks,
        ])->toArray();
    }

    /**
     * Get school name from configuration
     */
    private function getSchoolName(): string
    {
        return config('app.school_name', 'مدرسة');
    }
}
