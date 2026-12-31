<table class="table">
    <thead>
        <tr>
            <td colspan="9" data-type="s" style="font-weight: bold; background-color: #e0e0e0;">
                {{ $title }} — {{ $parent['name'] }} | الرقم القومي: {{ $parent['nid'] }} | العام الدراسي: {{ $academic_year }}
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
                <td data-type="s">
                    {{ $row['student_name'] }}
                    @if($row['is_paused'])
                        ({{ $row['withdrawn'] ? 'مسحوب ملفه' : 'محول' }})
                    @endif
                </td>
                <td data-type="s">{{ $row['classroom_display'] ?? (trim(($row['classroom'] ?? '') . ' ' . ($row['level'] ?? '')) ?: '—') }}</td>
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
        @if(($status_filter ?? 'all') !== 'all')
            <tr style="background-color: #eef2f7; font-weight: bold;">
                <td colspan="5">إجمالي المعروض</td>
                <td>{{ round(collect($installments)->sum('amount'), 2) }}</td>
                <td>{{ round(collect($installments)->sum('paid_amount'), 2) }}</td>
                <td colspan="2">{{ round(collect($installments)->sum('remaining'), 2) }}</td>
            </tr>
        @endif
        <tr style="background-color: #f8f9fa; font-weight: bold;">
            <td colspan="5">الإجمالي العام لجميع الخطط</td>
            <td>{{ $summary['total_scheduled'] }}</td>
            <td>{{ $summary['total_paid'] }}</td>
            <td colspan="2">{{ $summary['total_remaining'] }}</td>
        </tr>
    </tfoot>
</table>
