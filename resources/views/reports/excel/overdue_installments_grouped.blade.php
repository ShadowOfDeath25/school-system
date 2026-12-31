<table class="table">
    <thead>
        <tr>
            <td colspan="7" data-type="s" style="font-weight: bold; background-color: #e0e0e0;">{{ $title }}</td>
        </tr>
        <tr>
            <th style="font-weight:bold; background-color:#d0d0d0;">الصف / الفصل</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">عدد الفصول</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">العدد الفعلي</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">الطلاب المتأخرون</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">إجمالي الخطط</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المدفوع</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">إجمالي المتأخر</th>
        </tr>
    </thead>
    <tbody>
        @foreach($grades as $gradeData)
            @foreach($gradeData['classrooms'] as $classroom)
                <tr>
                    <td data-type="s">{{ $classroom['name'] }} {{ $classroom['language'] === 'لغات' ? '(لغات)' : '' }}</td>
                    <td></td>
                    <td>{{ $classroom['students_count'] }}</td>
                    <td>{{ $classroom['overdue_students_count'] }}</td>
                    <td>{{ $classroom['plan_total_sum'] }}</td>
                    <td>{{ $classroom['plan_paid_sum'] }}</td>
                    <td>{{ $classroom['overdue_sum'] }}</td>
                </tr>
            @endforeach
            <tr style="background-color: #cbcbcb; font-weight: bold;">
                <td>الصف {{ \App\Enums\Grade::tryFrom((int) $gradeData['grade'])?->label() ?? 'غير محدد' }}</td>
                <td>{{ $gradeData['totals']['classrooms_count'] }}</td>
                <td>{{ $gradeData['totals']['students_count'] }}</td>
                <td>{{ $gradeData['totals']['overdue_students_count'] }}</td>
                <td>{{ $gradeData['totals']['plan_total_sum'] }}</td>
                <td>{{ $gradeData['totals']['plan_paid_sum'] }}</td>
                <td>{{ $gradeData['totals']['overdue_sum'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
