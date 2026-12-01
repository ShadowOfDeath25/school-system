<x-styles/>

<x-pdf-header>
    <h3>كشف درجات الطلاب</h3>
    <p style="margin:4px 0 0;font-size:13px">
        {{ $grade_name }} — {{ $language }}
        @if ($semester !== 'both')
            — الفصل {{ $semester === 'الأول' ? 'الدراسي الأول' : 'الدراسي الثاني' }}
        @endif
        — العام: {{ $academic_year }}
    </p>
</x-pdf-header>

@if (($color_mode ?? 'colors') === 'colors')
    @include('reports.partials.marks_color_table', [
        'detailed' => $detailed ?? false,
    ])
@endif

@if (($color_mode ?? 'colors') === 'color_names')
    @include('reports.partials.color_name_marks_table', [
        'reportTitle' => 'كشف درجات الطلاب',
        'detailed' => $detailed ?? false,
        'excel' => false,
    ])
@endif
