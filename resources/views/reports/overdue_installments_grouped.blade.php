<x-styles/>

<x-pdf-header>
    <h3>{{ $title }}</h3>
</x-pdf-header>

<table class="table table-bordered pdf-portrait-table compact" style="margin-top:10px">
    <thead>
        <tr>
            <th>الصف / الفصل</th>
            <th>عدد الفصول</th>
            <th>العدد الفعلي</th>
            <th>الطلاب المتأخرون</th>
            <th>إجمالي الخطط</th>
            <th>المدفوع</th>
            <th>إجمالي المتأخر</th>
        </tr>
    </thead>
    <tbody>
        @foreach($grades as $gradeData)
            @foreach($gradeData['classrooms'] as $classroom)
                <tr>
                    <td>{{ $classroom['name'] }} {{ $classroom['language'] === 'لغات' ? '(لغات)' : '' }}</td>
                    <td></td>
                    <td style="text-align: center;">{{ $classroom['students_count'] }}</td>
                    <td style="text-align: center;">{{ $classroom['overdue_students_count'] }}</td>
                    <td>{{ number_format($classroom['plan_total_sum'], 2) }}</td>
                    <td>{{ number_format($classroom['plan_paid_sum'], 2) }}</td>
                    <td>{{ number_format($classroom['overdue_sum'], 2) }}</td>
                </tr>
            @endforeach
            <tr style="background-color: #cbcbcb; font-weight: bold;">
                <td style="text-align: center;">الصف {{ \App\Enums\Grade::tryFrom((int) $gradeData['grade'])?->label() ?? 'غير محدد' }}</td>
                <td style="text-align: center;">{{ $gradeData['totals']['classrooms_count'] }}</td>
                <td style="text-align: center;">{{ number_format($gradeData['totals']['students_count']) }}</td>
                <td style="text-align: center;">{{ number_format($gradeData['totals']['overdue_students_count']) }}</td>
                <td>{{ number_format($gradeData['totals']['plan_total_sum'], 2) }}</td>
                <td>{{ number_format($gradeData['totals']['plan_paid_sum'], 2) }}</td>
                <td>{{ number_format($gradeData['totals']['overdue_sum'], 2) }} ج.م</td>
            </tr>
        @endforeach
    </tbody>
</table>
