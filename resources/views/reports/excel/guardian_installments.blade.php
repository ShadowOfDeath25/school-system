<table class="table">
    <thead>
        <tr>
            <td colspan="9" style="font-weight: bold; background-color: #e0e0e0;">
                {{ $title }} — {{ $parent['name'] }} | الرقم القومي: {{ $parent['nid'] }} | العام الدراسي: {{ $academic_year }} | التصفية: {{ $status_filter_label }}
            </td>
        </tr>
        <tr>
            <th style="font-weight:bold; background-color:#d0d0d0;">م</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">الطالب</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">الفصل</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">رقم القسط</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">تاريخ الاستحقاق</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">القيمة</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المدفوع</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المتبقي</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">الحالة</th>
        </tr>
    </thead>
    <tbody>
        @foreach($installments as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    {{ $row['student_name'] }}
                    @if($row['is_paused'])
                        ({{ $row['withdrawn'] ? 'منسحب' : 'محول' }})
                    @endif
                </td>
                <td>{{ $row['classroom_display'] ?? (trim(($row['classroom'] ?? '') . ' ' . ($row['level'] ?? '')) ?: '—') }}</td>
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
            <td colspan="5">الإجمالي العام لجميع الخطط</td>
            <td>{{ $summary['total_scheduled'] }}</td>
            <td>{{ $summary['total_paid'] }}</td>
            <td colspan="2">{{ $summary['total_remaining'] }}</td>
        </tr>
    </tfoot>
</table>
