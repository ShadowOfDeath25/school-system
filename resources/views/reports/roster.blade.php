<x-styles/>

<x-pdf-header>
    <h3>{{$title}}</h3>
</x-pdf-header>

<table class="table table-bordered pdf-portrait-table ultra-compact" style="margin-top:10px">
    <thead>
        <tr>
            <th style="width: 3.5%;">م</th>
            <th style="width: 15%;">الاسم</th>
            <th style="width: 11.5%;">الرقم القومى</th>
            <th style="width: 8%;">تاريخ الميلاد</th>
            <th style="width: 6.5%;">السن</th>
            <th style="width: 8%;">تاريخ الدخول</th>
            <th style="width: 6%;">الحالة</th>
            <th style="width: 5%;">النوع</th>
            <th style="width: 5.5%;">الديانة</th>
            <th style="width: 8%;">الفصل</th>
            <th style="width: 13.5%;">ولى الامر</th>
            <th style="width: 9.5%;">التليفون</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $index => $student)
            <tr>
                <td style="text-align: center;">{{ $index + 1 }}</td>
                <td>{{ $student['name_in_arabic'] }}</td>
                <td style="text-align: center;">{{ $student['nid'] }}</td>
                <td style="text-align: center;">{{ formatPdfDateRtl($student['birth_date_display'] ?? $student['birth_date'] ?? null) }}</td>
                <td style="text-align: center;">{{ $student['age_display'] }}</td>
                <td style="text-align: center;">{{ formatPdfDateRtl($student['entry_date'] ?? null) }}</td>
                <td style="text-align: center;">{{ $student['status'] }}</td>
                <td style="text-align: center;">{{ $student['gender'] === 'male' ? 'ذكر' : 'انثى' }}</td>
                <td style="text-align: center;">{{ $student['religion'] }}</td>
                <td>{{ $student['classroom_name'] }}</td>
                <td>{{ $student['guardian_name'] }}</td>
                <td style="text-align: center;">{{ $student['guardian_phone'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
