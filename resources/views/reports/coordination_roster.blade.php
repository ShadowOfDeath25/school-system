<x-styles/>
<style>
    .classroom-header-box {
        margin-top: 12px;
        margin-bottom: 10px;
        padding: 8px 14px;
        background-color: #f3f4f6;
        border: 1px solid #d1d5db;
        border-radius: 4px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .classroom-header-box h3 {
        margin: 0;
        font-size: 14.5px;
        font-weight: bold;
    }
    .classroom-meta {
        font-size: 11.5px;
        color: #374151;
        display: flex;
        gap: 14px;
    }
    .table-coordination {
        width: 100%;
        border-collapse: collapse;
        margin-top: 6px;
        margin-bottom: 10px;
        font-size: 9.5px;
        table-layout: fixed;
    }
    .table-coordination thead {
        display: table-header-group;
    }
    .table-coordination tr {
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .table-coordination th,
    .table-coordination td {
        border: 1px solid #374151;
        padding: 3.5px 3px;
        text-align: center;
        vertical-align: middle;
        word-break: break-word;
        line-height: 1.25;
    }
    .table-coordination th {
        background-color: #e5e7eb;
        color: #111827;
        font-weight: bold;
    }
    .table-coordination td {
        background-color: #ffffff;
        color: #111827;
    }
    .table-coordination td.student-name {
        text-align: right;
        font-weight: 500;
        padding-right: 6px;
    }
    .table-coordination td.phone-cell,
    .table-coordination td.nid-cell {
        font-size: 9px;
    }

    .coordination-signatures {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        padding: 10px 28px 0;
        font-size: 11px;
        font-weight: bold;
        color: #111827;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .coordination-sig-col {
        display: flex;
        flex-direction: column;
        gap: 10px;
        min-width: 140px;
    }

    .page-break {
        page-break-after: always;
    }
</style>

@forelse($gradeGroups as $group)
    @if(!$loop->first)
        <div class="page-break"></div>
    @endif

    <x-pdf-header>
        <h3>{{ $title }}</h3>
    </x-pdf-header>

    <div class="classroom-header-box">
        <h3>كشف بأسماء طلبة وطالبات — الفرقة {{ $group['ordinal_grade'] }} {{ $group['level'] }}</h3>
        <div class="classroom-meta">
            <span><strong>العام الدراسي: </strong>{{ $academic_year }}</span>
            <span><strong>عدد الطلاب: </strong>{{ $group['students']->count() }}</span>
        </div>
    </div>

    <table class="table-coordination">
        <thead>
            <tr>
                <th rowspan="2" style="width: 24px;">م</th>
                <th rowspan="2" style="width: 175px; text-align: right; padding-right: 6px;">اسم التلميذ طبقا لشهادة الميلاد</th>
                <th colspan="3" style="width: 78px;">تاريخ الميلاد</th>
                <th colspan="3" style="width: 72px;">السن في اول اكتوبر</th>
                <th rowspan="2" style="width: 44px;">الجنسية</th>
                <th rowspan="2" style="width: 44px;">الديانة</th>
                <th rowspan="2" style="width: 36px;">النوع</th>
                <th rowspan="2" style="width: 48px;">حالة القيد</th>
                <th rowspan="2" style="width: 85px;">العنوان</th>
                <th rowspan="2" style="width: 102px;">الرقم القومي</th>
                <th rowspan="2" style="width: 112px;">تليفون ولي الامر</th>
            </tr>
            <tr>
                <th>يوم</th>
                <th>شهر</th>
                <th>سنة</th>
                <th>يوم</th>
                <th>شهر</th>
                <th>سنة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($group['students'] as $index => $student)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td class="student-name">{{ $student['name_in_arabic'] }}</td>
                    <td>{{ $student['birth_day'] }}</td>
                    <td>{{ $student['birth_month'] }}</td>
                    <td>{{ $student['birth_year'] }}</td>
                    <td>{{ $student['age_days'] }}</td>
                    <td>{{ $student['age_months'] }}</td>
                    <td>{{ $student['age_years'] }}</td>
                    <td>{{ $student['nationality'] }}</td>
                    <td>{{ $student['religion'] }}</td>
                    <td>{{ $student['gender'] }}</td>
                    <td>{{ $student['status'] }}</td>
                    <td>{{ $student['address'] }}</td>
                    <td class="nid-cell">{{ $student['nid'] }}</td>
                    <td class="phone-cell">{{ $student['guardian_phone'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="15" style="padding: 14px; color: #6b7280;">لا يوجد طلاب</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="coordination-signatures">
        <div class="coordination-sig-col">
            <span>كتبه:</span>
            <span>راجع الكتابة:</span>
        </div>
        <div class="coordination-sig-col">
            <span>املاه:</span>
            <span>راجع الاملاء:</span>
        </div>
        <div class="coordination-sig-col">
            <span>مدير المدرسة</span>
        </div>
    </div>
@empty
    <x-pdf-header>
        <h3>{{ $title }}</h3>
    </x-pdf-header>
    <p style="text-align: center; padding: 24px; color: #6b7280;">لا توجد بيانات</p>
@endforelse
