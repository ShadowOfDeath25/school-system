<x-styles/>

<x-pdf-header>
    <h3>نتائج امتحانات نهاية الفصل</h3>
    <p style="margin:4px 0 0;font-size:13px">
        {{ $grade_name }} — {{ $language }}
        — الفصل {{ $semester === 'الأول' ? 'الدراسي الأول' : 'الدراسي الثاني' }}
        — العام: {{ $academic_year }}
    </p>
</x-pdf-header>

@if (($color_mode ?? 'colors') === 'colors')
    @include('reports.partials.marks_color_table', [
        'detailed' => true,
    ])
@endif

@if (($color_mode ?? 'colors') === 'color_names')
    @include('reports.partials.color_name_marks_table', [
        'reportTitle' => 'نتائج امتحانات نهاية الفصل',
        'detailed' => true,
        'excel' => false,
    ])
@endif
