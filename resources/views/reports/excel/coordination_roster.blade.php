<table>
    <thead>
        <tr>
            <th colspan="15" style="font-weight: bold; background-color: #d0d0d0; text-align: center; font-size: 14px;">
                {{ $title }} - العام الدراسي: {{ $academic_year }}
            </th>
        </tr>
    </thead>
    <tbody>
        @foreach($gradeGroups as $group)
            <tr>
                <td colspan="15" style="font-weight: bold; background-color: #cfe2ff; text-align: right;">
                    كشف بأسماء طلبة وطالبات الفرقة {{ $group['ordinal_grade'] }} {{ $group['level'] }}
                </td>
            </tr>
            <tr style="font-weight: bold; background-color: #e0e0e0; text-align: center;">
                <th rowspan="2">م</th>
                <th rowspan="2">اسم التلميذ طبقا لشهادة الميلاد</th>
                <th colspan="3">تاريخ الميلاد</th>
                <th colspan="3">السن في اول اكتوبر</th>
                <th rowspan="2">الجنسية</th>
                <th rowspan="2">الديانة</th>
                <th rowspan="2">النوع</th>
                <th rowspan="2">حالة القيد</th>
                <th rowspan="2">العنوان</th>
                <th rowspan="2">الرقم القومي</th>
                <th rowspan="2">تليفون ولي الامر</th>
            </tr>
            <tr style="font-weight: bold; background-color: #e0e0e0; text-align: center;">
                <th>يوم</th>
                <th>شهر</th>
                <th>سنة</th>
                <th>يوم</th>
                <th>شهر</th>
                <th>سنة</th>
            </tr>
            @forelse($group['students'] as $index => $student)
                <tr>
                    <td style="text-align: center;">{{ $index + 1 }}</td>
                    <td>{{ $student['name_in_arabic'] }}</td>
                    <td style="text-align: center;">{{ $student['birth_day'] }}</td>
                    <td style="text-align: center;">{{ $student['birth_month'] }}</td>
                    <td style="text-align: center;">{{ $student['birth_year'] }}</td>
                    <td style="text-align: center;">{{ $student['age_days'] }}</td>
                    <td style="text-align: center;">{{ $student['age_months'] }}</td>
                    <td style="text-align: center;">{{ $student['age_years'] }}</td>
                    <td style="text-align: center;">{{ $student['nationality'] }}</td>
                    <td style="text-align: center;">{{ $student['religion'] }}</td>
                    <td style="text-align: center;">{{ $student['gender'] }}</td>
                    <td style="text-align: center;">{{ $student['status'] }}</td>
                    <td>{{ $student['address'] }}</td>
                    <td data-type="s" style="text-align: center;">{{ $student['nid'] }}</td>
                    <td data-type="s" style="text-align: center;">{{ $student['guardian_phone'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="15" style="text-align: center;">لا يوجد طلاب</td>
                </tr>
            @endforelse
            <tr>
                <td colspan="15"></td>
            </tr>
        @endforeach
    </tbody>
</table>
