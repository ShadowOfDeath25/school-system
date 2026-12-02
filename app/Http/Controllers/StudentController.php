<?php

namespace App\Http\Controllers;

use App\Http\Requests\Student\LookupStudentsByParentRequest;
use App\Http\Requests\Student\StoreStudentRequest;
use App\Http\Requests\Student\UpdateStudentRequest;
use App\Http\Resources\StudentResource;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentTransfer;
use App\Services\StudentPaymentsService;
use App\Traits\HasCRUD;
use App\Traits\HasFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    use HasCRUD;
    use HasFilters;

    protected string $model = Student::class;

    protected string $storeRequest = StoreStudentRequest::class;

    protected string $updateRequest = UpdateStudentRequest::class;

    protected string $resource = StudentResource::class;

    protected array $filterable = [
        'classroom', 'classroom.level', 'classroom.academic_year', 'classroom.grade', 'language',
    ];

    protected array $searchable = [
        'name_in_arabic', 'name_in_english', 'nid', 'reg_number',
    ];

    protected array $relationsToLoad = ['classroom', 'parents', 'guardian'];

    protected function applySearch(Builder $query, string $search): void
    {
        $query->searchByFullName($search);
    }

    public function query()
    {
        $query = Student::query()->with($this->relationsToLoad);

        if (request()->has('withdrawn')) {
            $query->where('withdrawn', true);
        } elseif (! request()->has('includeWithdrawn')) {
            $query->where(function ($q) {
                $q->where('withdrawn', false)
                    ->orWhereNull('withdrawn');
            });
        }

        if (request()->has('transferred_out')) {
            $query->where('transferred_out', true);
        } elseif (! request()->has('includeTransferredOut')) {
            $query->where('transferred_out', false);
        }

        return $query;
    }

    public function show(Student $student)
    {
        return StudentResource::make($student->load($this->relationsToLoad));
    }

    public function store(StoreStudentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $parentData = Arr::pull($validated, 'parents', []);
        $parentMode = Arr::pull($validated, 'parent_mode', 'first');
        $existingNids = Arr::pull($validated, 'existing_nids', []);
        $guardianType = Arr::pull($validated, 'guardian_type', 'father');
        Arr::pull($validated, 'guardian_relationship');
        Arr::pull($validated, 'guardian_name');
        Arr::pull($validated, 'guardian_nid');
        Arr::pull($validated, 'guardian_phone_number');
        Arr::pull($validated, 'guardian_job');
        Arr::pull($validated, 'guardian_edu');
        $transferredIn = Arr::pull($validated, 'transferred_in', false);
        $previousSchool = Arr::pull($validated, 'previous_school');
        $transferNotes = Arr::pull($validated, 'transfer_notes');
        $studentData = $validated;
        $photo = Arr::pull($studentData, 'photo');

        if ($parentMode === 'sibling') {
            $nids = array_column($parentData, 'nid');
            $foundParents = Guardian::whereIn('nid', $nids)->get()->keyBy('nid');

            $existing = [];
            $missing = [];

            foreach ($parentData as $i => $parent) {
                if (isset($foundParents[$parent['nid']])) {
                    $g = $foundParents[$parent['nid']];
                    $existing[] = [
                        'nid' => $g->nid,
                        'name' => $g->name,
                        'gender' => $g->gender,
                        'index' => $i,
                    ];
                } else {
                    $missing[] = [
                        'nid' => $parent['nid'],
                        'gender' => $parent['gender'],
                        'index' => $i,
                    ];
                }
            }

            if (count($missing) === 2) {
                return response()->json([
                    'message' => 'لا يوجد سجلات للوالدين',
                    'parent_check' => ['case' => 'none_found'],
                ], 422);
            }

            if (count($missing) === 1) {
                $role = $missing[0]['gender'] === 'male' ? 'الأب' : 'الأم';
                $existingRole = $existing[0]['gender'] === 'male' ? 'الأب' : 'الأم';
                return response()->json([
                    'message' => "لم يتم العثور على ولي أمر $role. تم العثور على $existingRole: {$existing[0]['name']}. الرجاء إدخال بيانات $role",
                    'parent_check' => [
                        'case' => 'one_found',
                        'existing' => $existing,
                        'missing' => $missing,
                    ],
                ], 422);
            }
        }

        $student = DB::transaction(function () use ($studentData, $parentData, $parentMode, $existingNids, $guardianType, $transferredIn, $previousSchool, $transferNotes, $photo) {
            if (! empty($studentData['classroom_id'])) {
                $newClassroom = Classroom::withCount(['students' => function ($query) {
                    $query->where('withdrawn', false)
                        ->orWhereNull('withdrawn');
                }])->findOrFail($studentData['classroom_id']);

                if ($newClassroom->students_count >= $newClassroom->max_capacity) {
                    throw ValidationException::withMessages([
                        'classroom_id' => ['الفصل المختار ممتلئ.'],
                    ]);
                }
            }

            $student = new Student($studentData);
            $student->save();

            if ($photo) {
                $path = $photo->store('photos/students', 'public');
                $student->photo = $path;
                $student->save();
            }

            $parentIds = [];
            foreach ($parentData as $parent) {
                if ($parentMode === 'mixed' && in_array($parent['nid'], $existingNids)) {
                    $existingParent = Guardian::where('nid', $parent['nid'])->firstOrFail();
                    $parentIds[] = $existingParent->id;
                } else {
                    $newOrFoundParent = Guardian::firstOrCreate(
                        ['nid' => $parent['nid']],
                        $parent
                    );
                    $parentIds[] = $newOrFoundParent->id;
                }
            }

            if (! empty($parentIds)) {
                $student->parents()->attach($parentIds);
                $guardianId = match ($guardianType) {
                    'father' => $parentIds[0] ?? null,
                    'mother' => $parentIds[1] ?? null,
                    'other' => $parentIds[2] ?? $parentIds[0],
                };
                $student->guardian_id = $guardianId;
                $student->save();
            }

            if ($transferredIn && $previousSchool) {
                $activeYear = AcademicYear::activeCached();
                StudentTransfer::create([
                    'student_id' => $student->id,
                    'direction' => 'incoming',
                    'other_school_name' => $previousSchool,
                    'notes' => $transferNotes,
                    'transfer_date' => now(),
                    'academic_year' => $activeYear?->name ?? now()->year,
                    'created_by' => request()->user()?->id,
                ]);
            }

            return $student;
        });

        return (new $this->resource($student->load($this->relationsToLoad)))->response()->setStatusCode(201);
    }

    public function update(UpdateStudentRequest $request, Student $student): StudentResource
    {

        $validated = $request->validated();

        DB::transaction(function () use ($student, $validated, $request) {
            $newClassroom = null;
            $oldClassroomId = $student->classroom_id;

            if ($request->has('classroom_id')) {
                $newClassroomId = $validated['classroom_id'] ?? null;
                if ($newClassroomId !== $oldClassroomId && $newClassroomId) {
                    if ($student->withdrawn || $student->transferred_out) {
                        throw ValidationException::withMessages([
                            'classroom_id' => ['لا يمكن نقل طالب تم سحب ملفه أو تحويله خارج المدرسة.'],
                        ]);
                    }

                    $newClassroom = Classroom::withCount(['students' => function ($query) {
                        $query->where('withdrawn', false)
                            ->orWhereNull('withdrawn');
                    }])
                        ->findOrFail($newClassroomId);

                    if ($newClassroom->students_count >= $newClassroom->max_capacity) {
                        throw ValidationException::withMessages([
                            'classroom_id' => ['الفصل المختار ممتلئ.'],
                        ]);
                    }

                    $studentGrade = $validated['grade'] ?? $student->grade ?? $student->classroom?->grade;
                    if ($studentGrade && (string) $newClassroom->grade !== (string) $studentGrade) {
                        throw ValidationException::withMessages([
                            'classroom_id' => ['الفصل المختار لا يطابق الصف الدراسي للطالب.'],
                        ]);
                    }

                    $studentLanguage = $validated['language'] ?? $student->language;
                    if ($studentLanguage && $newClassroom->language !== $studentLanguage) {
                        throw ValidationException::withMessages([
                            'classroom_id' => ['الفصل المختار لا يطابق لغة الطالب.'],
                        ]);
                    }

                    $studentAcademicYear = $student->classroom?->academic_year ?? AcademicYear::activeCached()?->name;
                    if ($studentAcademicYear && $newClassroom->academic_year !== $studentAcademicYear) {
                        throw ValidationException::withMessages([
                            'classroom_id' => ['الفصل المختار لا يطابق العام الدراسي للطالب.'],
                        ]);
                    }
                }
            }
            $parentData = Arr::pull($validated, 'parents');
            $guardianType = Arr::pull($validated, 'guardian_type');
            
            if ($request->hasFile('photo')) {
                $photo = Arr::pull($validated, 'photo');
                $path = $photo->store('photos/students', 'public');
                $student->photo = $path;
            }

            $student->update($validated);

            if ($request->has('classroom_id')) {
                $newClassroomId = $validated['classroom_id'] ?? null;
                if ($newClassroomId !== $oldClassroomId && $newClassroomId) {
                    $academicYear = $newClassroom?->academic_year
                        ?? $student->classroom?->academic_year
                        ?? AcademicYear::activeCached()?->name
                        ?? (string) now()->year;
                    $grade = (int) ($student->grade ?? $student->classroom?->grade ?? $newClassroom?->grade ?? 1);

                    StudentEnrollment::create([
                        'student_id' => $student->id,
                        'from_grade' => $grade,
                        'to_grade' => $grade,
                        'from_classroom_id' => $oldClassroomId,
                        'to_classroom_id' => $newClassroomId,
                        'from_academic_year' => $academicYear,
                        'to_academic_year' => $academicYear,
                        'status' => 'نقل داخلي',
                        'reason' => 'نقل داخلي',
                        'enrolled_at' => now(),
                    ]);
                }
            }
            if ($request->has('parents')) {
                $parentIds = collect($parentData)->map(function ($parent) {
                    if (empty($parent['nid'])) {
                        return null;
                    }

                    return Guardian::firstOrCreate(
                        ['nid' => $parent['nid']],
                        $parent
                    )->id;
                })->filter();
                $student->parents()->sync($parentIds);
                $guardianId = match ($guardianType ?? 'father') {
                    'father' => $parentIds->first(),
                    'mother' => $parentIds->count() > 1 ? $parentIds->values()->get(1) : $parentIds->first(),
                    'other' => $parentIds->last(),
                };
                $student->guardian_id = $guardianId;
                $student->save();
            }
        });

        return new $this->resource($student->load($this->relationsToLoad));
    }

    public function getPayments(Request $request, Student $student)
    {
        $request->validate([
            'academic_year' => ['required', 'exists:academic_years,name'],
            'student' => ['exists:students,id'],
        ]);
        $service = new StudentPaymentsService;

        return response()->json($service->getStudentPayments($student, $request->input('academic_year')));
    }

    public function getParentPayments(Request $request, Student $student)
    {
        $request->validate([
            'academic_year' => ['required', 'exists:academic_years,name'],
        ]);

        $parentIds = $student->parents()->pluck('parent_id');
        $siblingIds = GuardianStudent::whereIn('parent_id', $parentIds)
            ->where('student_id', '!=', $student->id)
            ->pluck('student_id')
            ->push($student->id)
            ->unique();

        $siblings = Student::whereIn('id', $siblingIds)->with('parents')->get()->keyBy('id');
        $service = new StudentPaymentsService;
        $academicYear = $request->input('academic_year');

        $aggregated = [
            'required' => [],
            'paid' => [],
            'exemptions' => [],
            'remaining' => [],
            'total' => ['required' => 0, 'paid' => 0, 'exemption' => 0, 'remaining' => 0],
        ];

        foreach ($siblings as $sibling) {
            $payments = $service->getStudentPayments($sibling, $academicYear);

            foreach (StudentPaymentsService::PAYMENT_TYPES as $type) {
                $aggregated['required'][$type] = ($aggregated['required'][$type] ?? 0) + ($payments['required'][$type] ?? 0);
                $aggregated['paid'][$type] = ($aggregated['paid'][$type] ?? 0) + ($payments['paid'][$type] ?? 0);
                $aggregated['remaining'][$type] = ($aggregated['remaining'][$type] ?? 0) + ($payments['remaining'][$type] ?? 0);
            }

            $aggregated['exemptions']['exemptions'] = ($aggregated['exemptions']['exemptions'] ?? 0) + ($payments['exemptions']['exemptions'] ?? 0);
            $aggregated['total']['required'] += $payments['total']['required'] ?? 0;
            $aggregated['total']['paid'] += $payments['total']['paid'] ?? 0;
            $aggregated['total']['exemption'] += $payments['total']['exemption'] ?? 0;
            $aggregated['total']['remaining'] += $payments['total']['remaining'] ?? 0;
        }

        return response()->json([
            'siblings' => $siblings->values()->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->full_name,
            ]),
            ...$aggregated,
        ]);
    }

    public function requiredExams(Request $request, Student $student)
    {
        return $student->required_exams;
    }

    public function byParent(LookupStudentsByParentRequest $request): JsonResponse
    {
        $nid = $request->validated('nid');
        $includeInactive = $request->boolean('include_inactive');

        $guardian = Guardian::where('nid', $nid)->first();

        if (! $guardian) {
            return response()->json([
                'message' => 'لم يتم العثور على ولي أمر بهذا الرقم القومي',
                'parent' => null,
                'students' => [],
                'counts' => [
                    'active' => 0,
                    'inactive' => 0,
                    'total' => 0,
                ],
            ], 404);
        }

        $allStudents = Student::query()
            ->with($this->relationsToLoad)
            ->where(function (Builder $q) use ($guardian) {
                $q->where('guardian_id', $guardian->id)
                    ->orWhereHas('parents', fn (Builder $pq) => $pq->where('parents.id', $guardian->id));
            })
            ->orderBy('name_in_arabic')
            ->get();

        [$activeStudents, $inactiveStudents] = $allStudents->partition(
            static fn (Student $student): bool => $student->isActive()
        );
        $visibleStudents = $includeInactive ? $allStudents : $activeStudents->values();

        $allParentIds = $visibleStudents->flatMap(
            static fn (Student $student) => $student->parents->pluck('id')
        )->unique();

        if ($allParentIds->isNotEmpty()) {
            $pivotByParent = GuardianStudent::whereIn('parent_id', $allParentIds)
                ->get(['parent_id', 'student_id'])
                ->groupBy('parent_id');

            foreach ($visibleStudents as $student) {
                $student->preloadedHasSiblings = $student->parents->contains(
                    static fn (Guardian $parent): bool => $pivotByParent
                        ->get($parent->id, collect())
                        ->contains(static fn ($pivot): bool => (int) $pivot->student_id !== (int) $student->id)
                );
            }
        } else {
            foreach ($visibleStudents as $student) {
                $student->preloadedHasSiblings = false;
            }
        }

        return response()->json([
            'parent' => [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'nid' => $guardian->nid,
                'phone_number' => $guardian->phone_number,
                'job' => $guardian->job,
                'edu' => $guardian->edu,
                'gender' => $guardian->gender,
                'relationship' => $guardian->relationship,
            ],
            'students' => StudentResource::collection($visibleStudents)->resolve(),
            'counts' => [
                'active' => $activeStudents->count(),
                'inactive' => $inactiveStudents->count(),
                'total' => $allStudents->count(),
            ],
        ]);
    }
}
