<table class="table">
    <thead>
        <tr>
            <td colspan="11" data-type="s" style="font-weight: bold; background-color: #e0e0e0;">
                {{ $title }} | العام الدراسي: {{ $academic_year }} | حتى تاريخ: {{ $as_of }}
            </td>
        </tr>
        <tr>
            <th style="font-weight:bold; background-color:#d0d0d0;">م</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">رقم القيد</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">اسم الطالب</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">الفصل</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">تليفون ولي الأمر</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">رقم القسط</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">تاريخ الاستحقاق</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">قيمة القسط</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المدفوع</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المتبقي</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">الحالة</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td data-type="s" style="text-align: center;">{{ $row['reg_number'] ?? '—' }}</td>
                <td data-type="s">
                    {{ $row['student_name'] }}
                    @if($row['is_paused'])
                        ({{ $row['withdrawn'] ? 'مسحوب ملفه' : 'محول' }})
                    @endif
                </td>
                <td data-type="s">{{ $row['classroom_display'] ?? (trim(($row['classroom'] ?? '') . ' ' . ($row['level'] ?? '')) ?: '—') }}</td>
                <td data-type="s" style="text-align: center;">{{ $row['parent_phones'] }}</td>
                <td>{{ $row['sequence'] }}</td>
                <td>{{ $row['due_date'] }}</td>
                <td>{{ $row['amount'] }}</td>
                <td>{{ $row['paid_amount'] }}</td>
                <td>{{ $row['remaining'] }}</td>
                <td>{{ $row['status_label'] }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr style="background-color: #f8f9fa; font-weight: bold;">
            <td colspan="9" style="text-align: center;">إجمالي المتبقي</td>
            <td colspan="2" style="text-align: center;">{{ $total_remaining }}</td>
        </tr>
    </tfoot>
</table>
