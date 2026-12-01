@php
    $subjectChunks = chunkReportSubjects($gradeData['subjects'], fn () => 1, 4);
@endphp

<x-pdf-header>
    <h3>احصائيات الفصول</h3>
    <p style="margin:4px 0 0;font-size:13px">
        {{ $gradeData['grade_name'] }} — {{ $gradeData['language'] }}
        — الفصل {{ $gradeData['semester'] === 'الأول' ? 'الدراسي الأول' : 'الدراسي الثاني' }}
        — العام: {{ $gradeData['academic_year'] }}
    </p>
</x-pdf-header>

@foreach ($subjectChunks as $chunk)
    <div class="pdf-subtable-wrap">
        @if (count($subjectChunks) > 1)
            <div style="font-size:11px;font-weight:bold;color:#374151;margin-bottom:4px">
                مجموعة المواد ({{ $loop->iteration }} / {{ $loop->count }})
            </div>
        @endif
        <table class="table table-bordered pdf-portrait-table compact" style="margin-top:0">
            <thead>
                <tr>
                    <th rowspan="2" style="vertical-align:middle">الفصل</th>
                    <th rowspan="2" style="vertical-align:middle">مقيد</th>
                    @foreach ($chunk['subjects'] as $subj)
                        <th colspan="3" style="text-align:center">
                            {{ $subj['name'] }}<br><small>({{ $subj['max'] }})</small>
                        </th>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($chunk['subjects'] as $subj)
                        <th style="font-size:10px">حاضر</th>
                        <th style="font-size:10px">ناجح</th>
                        <th style="font-size:10px">%</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($gradeData['classrooms'] as $classroom)
                    <tr>
                        <td>{{ $classroom['name'] }}</td>
                        <td style="text-align:center">{{ $classroom['total_students'] }}</td>
                        @foreach (collect($classroom['subject_stats'])->slice($chunk['offset'], $chunk['length']) as $stat)
                            <td style="text-align:center">{{ $stat['attempted'] }}</td>
                            <td style="text-align:center">{{ $stat['succeeded'] }}</td>
                            <td style="text-align:center;font-weight:bold">{{ $stat['percentage'] }}%</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($chunk['subjects']) * 3 + 2 }}" style="text-align:center;color:#7f8c8d">
                            لا توجد بيانات
                        </td>
                    </tr>
                @endforelse
                @if (isset($gradeData['totals_row']))
                    <tr style="font-weight:bold;background:#f0f0f0">
                        <td>{{ $gradeData['totals_row']['name'] }}</td>
                        <td style="text-align:center">{{ $gradeData['totals_row']['total_students'] }}</td>
                        @foreach (collect($gradeData['totals_row']['subject_stats'])->slice($chunk['offset'], $chunk['length']) as $stat)
                            <td style="text-align:center">{{ $stat['attempted'] }}</td>
                            <td style="text-align:center">{{ $stat['succeeded'] }}</td>
                            <td style="text-align:center;font-weight:bold">{{ $stat['percentage'] }}%</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
@endforeach
