<x-styles/>

<style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Arial', sans-serif;
        direction: rtl;
        font-size: 11px;
    }

    .page {
        width: 210mm;
        height: 297mm;
        display: grid;
        grid-template-columns: 1fr 1fr;
        grid-template-rows: 1fr 1fr;
        gap: 2mm;
        padding: 10mm;
        background: white;
    }

    .ticket-cell {
        border: 1px dashed #333;
        padding: 8mm;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        text-align: center;
        page-break-inside: avoid;
    }

    .school-header {
        font-weight: bold;
        font-size: 10px;
        margin-bottom: 4mm;
        border-bottom: 1px solid #333;
        padding-bottom: 2mm;
    }

    .student-info {
        font-size: 10px;
        margin-bottom: 2mm;
    }

    .student-name {
        font-weight: bold;
        font-size: 11px;
        margin-bottom: 1mm;
    }

    .seat-number-container {
        margin: 3mm 0;
        padding: 2mm;
        border: 2px solid #333;
        border-radius: 3px;
    }

    .seat-number-label {
        font-size: 8px;
        font-weight: bold;
    }

    .seat-number {
        font-size: 20px;
        font-weight: bold;
        line-height: 1;
        margin: 2mm 0;
    }

    .exam-hall {
        font-size: 10px;
        font-weight: bold;
        margin-top: 2mm;
    }

    .year-semester {
        font-size: 8px;
        margin-top: 1mm;
        color: #666;
    }

    /* Duplex timetable on reverse */
    .timetable-page {
        page-break-before: always;
        display: grid;
        grid-template-columns: 1fr 1fr;
        grid-template-rows: 1fr 1fr;
        gap: 2mm;
        padding: 10mm;
        width: 210mm;
        height: 297mm;
    }

    .timetable-cell {
        border: 1px dashed #333;
        padding: 5mm;
        font-size: 9px;
        display: flex;
        flex-direction: column;
        page-break-inside: avoid;
    }

    .timetable-header {
        font-weight: bold;
        font-size: 9px;
        text-align: center;
        margin-bottom: 3mm;
        border-bottom: 1px solid #333;
        padding-bottom: 2mm;
    }

    .timetable {
        width: 100%;
        border-collapse: collapse;
        font-size: 8px;
    }

    .timetable th,
    .timetable td {
        border: 1px solid #999;
        padding: 1mm;
        text-align: right;
    }

    .timetable th {
        background-color: #f0f0f0;
        font-weight: bold;
        font-size: 7px;
    }

    .timetable td {
        padding: 2mm;
    }

    .exam-date {
        font-size: 7px;
        white-space: nowrap;
    }

    @media print {
        body {
            margin: 0;
            padding: 0;
        }
        .page, .timetable-page {
            page-break-after: always;
            margin: 0;
            padding: 10mm;
        }
    }
</style>

<!-- Front side: 4 tickets per page -->
<div class="page">
    @foreach($students->take(4) as $student)
        @php
            $hallNumber = null;
            foreach ($hallMappings as $hall) {
                foreach ($hall['students'] as $hallStudent) {
                    if ($hallStudent['id'] == $student->id) {
                        $hallNumber = $hall['hall_number'];
                        break 2;
                    }
                }
            }
        @endphp
        <div class="ticket-cell">
            <div class="school-header">{{ $schoolName }}</div>
            <div class="student-name">{{ $student->student->full_name }}</div>
            <div class="student-info">
                <div>الصف: {{ \App\Enums\Grade::from((int)$student->student->grade)->label() }}</div>
            </div>
            <div class="seat-number-container">
                <div class="seat-number-label">رقم الجلوس</div>
                <div class="seat-number">{{ $student->assigned_number }}</div>
            </div>
            @if($hallNumber)
                <div class="exam-hall">لجنة {{ $hallNumber }}</div>
            @endif
            <div class="year-semester">{{ $academicYear }} - {{ $semester }}</div>
        </div>
    @endforeach
</div>

<!-- Handle remaining students (if more than 4) on additional pages -->
@if($students->count() > 4)
    @php $batchCount = ceil($students->count() / 4); @endphp
    @for ($batch = 1; $batch < $batchCount; $batch++)
        <div class="page">
            @foreach($students->slice($batch * 4, 4) as $student)
                @php
                    $hallNumber = null;
                    foreach ($hallMappings as $hall) {
                        foreach ($hall['students'] as $hallStudent) {
                            if ($hallStudent['id'] == $student->id) {
                                $hallNumber = $hall['hall_number'];
                                break 2;
                            }
                        }
                    }
                @endphp
                <div class="ticket-cell">
                    <div class="school-header">{{ $schoolName }}</div>
                    <div class="student-name">{{ $student->student->full_name }}</div>
                    <div class="student-info">
                        <div>الصف: {{ \App\Enums\Grade::from((int)$student->student->grade)->label() }}</div>
                    </div>
                    <div class="seat-number-container">
                        <div class="seat-number-label">رقم الجلوس</div>
                        <div class="seat-number">{{ $student->assigned_number }}</div>
                    </div>
                    @if($hallNumber)
                        <div class="exam-hall">لجنة {{ $hallNumber }}</div>
                    @endif
                    <div class="year-semester">{{ $academicYear }} - {{ $semester }}</div>
                </div>
            @endforeach
        </div>
    @endfor
@endif

<!-- Back side: Timetable (duplex) -->
<div class="timetable-page">
    @for ($i = 0; $i < 4; $i++)
        <div class="timetable-cell">
            <div class="timetable-header">جدول الامتحانات</div>
            @if($timetable && count($timetable) > 0)
                <table class="timetable">
                    <thead>
                        <tr>
                            <th>المادة</th>
                            <th>التاريخ</th>
                            <th>الوقت</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($timetable as $exam)
                            <tr>
                                <td>{{ $exam['subject_name'] }}</td>
                                <td class="exam-date">
                                    {{ \Carbon\Carbon::parse($exam['date'])->format('Y-m-d') }}
                                    <br>{{ $exam['day'] }}
                                </td>
                                <td>{{ $exam['time'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p style="text-align: center; color: #999;">لا توجد بيانات امتحانات</p>
            @endif
        </div>
    @endfor
</div>
