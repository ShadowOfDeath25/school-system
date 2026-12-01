@php
    $isDetailed = $detailed ?? false;
    $subjectChunks = chunkReportSubjects(
        $subjects,
        fn ($subj) => $isDetailed ? count($subj['components']) : 1,
        10
    );
@endphp

@foreach ($subjectChunks as $chunk)
    <div class="pdf-subtable-wrap">
        @if (count($subjectChunks) > 1)
            <div style="font-size:11px;font-weight:bold;color:#374151;margin-bottom:4px">
                مجموعة المواد ({{ $loop->iteration }} / {{ $loop->count }})
            </div>
        @endif
        <table class="table table-bordered pdf-portrait-table compact" style="margin-top:0">
            <thead>
                @if ($isDetailed)
                    <tr>
                        <th rowspan="2" style="vertical-align:middle">الطالب</th>
                        <th rowspan="2" style="vertical-align:middle">رقم الجلوس</th>
                        <th rowspan="2" style="vertical-align:middle">الفصل الدراسي</th>
                        @foreach ($chunk['subjects'] as $subj)
                            <th colspan="{{ count($subj['components']) }}">
                                {{ $subj['name'] }}<br><small>({{ $subj['max'] }})</small>
                            </th>
                        @endforeach
                    </tr>
                    <tr>
                        @foreach ($chunk['subjects'] as $subj)
                            @foreach ($subj['components'] as $comp)
                                <th>{{ $comp['name'] }}<br><small>({{ $comp['marks'] }})</small></th>
                            @endforeach
                        @endforeach
                    </tr>
                @else
                    <tr>
                        <th style="vertical-align:middle">الطالب</th>
                        <th style="vertical-align:middle">رقم الجلوس</th>
                        <th style="vertical-align:middle">الفصل الدراسي</th>
                        @foreach ($chunk['subjects'] as $subj)
                            <th>{{ $subj['name'] }}<br><small>({{ $subj['max'] }})</small></th>
                        @endforeach
                    </tr>
                @endif
            </thead>
            <tbody>
                @forelse ($students as $student)
                    <tr>
                        <td>{{ $student['name'] }}</td>
                        <td style="text-align:center">{{ $student['seat_number'] ?? '—' }}</td>
                        <td style="text-align:center">{{ $student['classroom_name'] ?? '—' }}</td>
                        @foreach (collect($student['marks'])->slice($chunk['offset'], $chunk['length']) as $mark)
                            <td style="text-align:center;background-color:{{ $mark['color'] }};color:#000;font-weight:bold">
                                {{ $mark['display'] }}
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 3 + $chunk['length'] }}" style="text-align:center;color:#7f8c8d">
                            لا توجد بيانات
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endforeach
