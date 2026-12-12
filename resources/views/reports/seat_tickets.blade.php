<x-styles/>

<style>
    @page { size: 210mm 297mm; margin: 0; }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    /* pdf.css makes body a 100vh flex column, which breaks pagination: reset to normal block flow */
    html, body { display: block; width: 210mm; height: auto; min-height: 0; }
    body { font-family: 'Arial', sans-serif; direction: rtl; font-size: 11px; }

    /* One sheet = 4 stacked tickets (4 x 74mm). Back sheet repeats the same row positions for duplex. */
    .sheet { width: 210mm; height: 296mm; overflow: hidden; page-break-after: always; break-after: page; }
    .sheet.last { page-break-after: auto; break-after: auto; }

    .cell {
        width: 210mm;
        height: 74mm;
        padding: 4mm 12mm;
        border-bottom: 1px dashed #333;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        page-break-inside: avoid;
    }

    /* Shared x-pdf-header, scaled down to fit the 74mm ticket */
    .cell .header { padding-block: 1mm; }
    .cell .header img { width: 15mm; height: 15mm; }
    .cell .school-data > span { font-size: 11px; line-height: 1.35; }
    .card-title { text-align: center; font-weight: bold; font-size: 11px; line-height: 1.4; }

    .box { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .box td { border: 1.5px solid #222; padding: 1mm 3mm; font-size: 12px; text-align: center; }
    .box td.label { font-weight: bold; background: #f0f0f0; width: 22%; }
    .box td.value { font-weight: bold; }
    .box td.big { font-size: 18px; font-weight: bold; }
    .box td.name { font-size: 14px; font-weight: bold; }

    .cell.back { justify-content: flex-start; }

    .timetable-header {
        font-weight: bold;
        font-size: 11px;
        text-align: center;
        border-bottom: 1px solid #333;
        padding-bottom: 1mm;
        margin-bottom: 2mm;
    }

    .timetable { width: 100%; border-collapse: collapse; font-size: 11px; }
    .timetable th, .timetable td { border: 1px solid #999; padding: 0.8mm 2mm; text-align: right; }
    .timetable th { background-color: #f0f0f0; font-weight: bold; }
    .exam-date { white-space: nowrap; }
</style>

@php
    $hallByAssignment = [];
    foreach ($hallMappings as $hall) {
        foreach ($hall['students'] as $hallStudent) {
            $hallByAssignment[$hallStudent['id']] = $hall['hall_number'];
        }
    }
    $chunks = $students->chunk(4);
@endphp

@foreach($chunks as $chunk)
    {{-- Front: tickets --}}
    <div class="sheet">
        @foreach($chunk as $student)
            @php $hallNumber = $hallByAssignment[$student->id] ?? null; @endphp
            <div class="cell">
                <x-pdf-header>
                    <div class="card-title">
                        بطاقة رقم جلوس طالب<br>
                        امتحان الفصل الدراسي {{ $semester }}<br>
                        للعام الدراسي {{ $academicYear }}
                    </div>
                </x-pdf-header>
                <table class="box">
                    <tr>
                        <td class="label">رقم الجلوس</td>
                        <td class="big">{{ $student->assigned_number }}</td>
                        <td class="label">اللجنة</td>
                        <td class="big">{{ $hallNumber ?? '-' }}</td>
                    </tr>
                </table>
                <table class="box">
                    <tr>
                        <td class="label">اسم الطالب</td>
                        <td class="name" colspan="3">{{ $student->student->full_name }}</td>
                    </tr>
                    <tr>
                        <td class="label">الصف</td>
                        <td class="value" colspan="3">{{ \App\Enums\Grade::from((int) $student->student->grade)->label() }}</td>
                    </tr>
                </table>
            </div>
        @endforeach
    </div>

    {{-- Back: timetable, same row positions as the fronts --}}
    <div class="sheet {{ $loop->last ? 'last' : '' }}">
        @foreach($chunk as $student)
            <div class="cell back">
                <div class="timetable-header">جدول الامتحانات</div>
                @if($timetable && count($timetable) > 0)
                    <table class="timetable">
                        <thead>
                            <tr>
                                <th>المادة</th>
                                <th>اليوم</th>
                                <th>التاريخ</th>
                                <th>الوقت</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($timetable as $exam)
                                <tr>
                                    <td>{{ $exam['subject_name'] }}</td>
                                    <td>{{ $exam['day'] }}</td>
                                    <td class="exam-date">{{ \Carbon\Carbon::parse($exam['date'])->format('d/m/Y') }}</td>
                                    <td>{{ $exam['time'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p style="text-align: center; color: #999;">لا توجد بيانات امتحانات</p>
                @endif
            </div>
        @endforeach
    </div>
@endforeach
