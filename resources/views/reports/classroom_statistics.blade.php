<x-styles/>

@if (isset($grades))
    @forelse ($grades as $gradeData)
        @include('reports.partials.classroom_statistics_grade', ['gradeData' => $gradeData])

        @if (!$loop->last)
            <div style="page-break-after:always"></div>
        @endif
    @empty
        <x-pdf-header>
            <h3>احصائيات الفصول</h3>
        </x-pdf-header>
        <p style="text-align:center;color:#7f8c8d;margin-top:20px">لا توجد بيانات</p>
    @endforelse
@else
    @include('reports.partials.classroom_statistics_grade', [
        'gradeData' => [
            'grade_name' => $grade_name,
            'language' => $language,
            'semester' => $semester,
            'academic_year' => $academic_year,
            'subjects' => $subjects,
            'classrooms' => $classrooms,
            'totals_row' => $totals_row ?? null,
        ],
    ])
@endif
