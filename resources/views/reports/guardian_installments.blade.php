<x-styles/>

<x-pdf-header>
    <h3>{{ $title }}</h3>
</x-pdf-header>

<div class="classroom-data">
    <h4>{{ $parent['name'] }}</h4>
    <div>
        <span><strong>الرقم القومي:</strong> {{ $parent['nid'] }}</span>
        |
        <span><strong>رقم الهاتف:</strong> {{ $parent['phone_number'] ?? '—' }}</span>
        |
        <span><strong>العام الدراسي:</strong> {{ $academic_year }}</span>
    </div>
</div>

<table class="table table-bordered pdf-portrait-table compact" style="margin-top: 10px;">
    <thead>
        <tr>
            <th>إجمالي الأقساط</th>
            <th>إجمالي المدفوع</th>
            <th>إجمالي المتبقي</th>
            <th>المتأخر ({{ $summary['overdue_count'] }})</th>
            <th>أقرب استحقاق</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ number_format((float) $summary['total_scheduled'], 2) }}</td>
            <td>{{ number_format((float) $summary['total_paid'], 2) }}</td>
            <td><strong>{{ number_format((float) $summary['total_remaining'], 2) }}</strong></td>
            <td style="color: #b00;">{{ number_format((float) $summary['overdue_amount'], 2) }}</td>
            <td>{{ $summary['next_due_date'] ?? '—' }}</td>
        </tr>
    </tbody>
</table>

<h4 style="margin-top: 14px; margin-bottom: 6px;">جدول الأقساط الموحد لجميع الأبناء</h4>
<table class="table table-bordered pdf-portrait-table compact">
    <thead>
        <tr>
            <th>م</th>
            <th>الطالب</th>
            <th>الفصل</th>
            <th>رقم القسط</th>
            <th>تاريخ الاستحقاق</th>
            <th>القيمة</th>
            <th>المدفوع</th>
            <th>المتبقي</th>
            <th>الحالة</th>
        </tr>
    </thead>
    <tbody>
        @forelse($installments as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    {{ $row['student_name'] }}
                    @if($row['is_paused'])
                        <span style="color: #b00; font-size: 10px;">({{ $row['withdrawn'] ? 'منسحب' : 'محول' }})</span>
                    @endif
                </td>
                <td>{{ $row['classroom_display'] ?? (trim(($row['classroom'] ?? '') . ' ' . ($row['level'] ?? '')) ?: '—') }}</td>
                <td>{{ $row['sequence'] }}</td>
                <td>{{ $row['due_date'] }}</td>
                <td>{{ number_format((float) $row['amount'], 2) }}</td>
                <td>{{ number_format((float) $row['paid_amount'], 2) }}</td>
                <td>{{ number_format((float) $row['remaining'], 2) }}</td>
                <td>{{ $row['status_label'] }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="9" style="text-align: center;">لا توجد أقساط مطابقة</td>
            </tr>
        @endforelse
        @if(($status_filter ?? 'all') !== 'all')
            <tr style="background-color: #eef2f7; font-weight: bold;">
                <td colspan="5">إجمالي المعروض</td>
                <td>{{ number_format((float) collect($installments)->sum('amount'), 2) }}</td>
                <td>{{ number_format((float) collect($installments)->sum('paid_amount'), 2) }}</td>
                <td colspan="2">{{ number_format((float) collect($installments)->sum('remaining'), 2) }} ج.م</td>
            </tr>
        @endif
        <tr style="background-color: #f8f9fa; font-weight: bold;">
            <td colspan="5">الإجمالي العام لجميع الخطط</td>
            <td>{{ number_format((float) $summary['total_scheduled'], 2) }}</td>
            <td>{{ number_format((float) $summary['total_paid'], 2) }}</td>
            <td colspan="2">{{ number_format((float) $summary['total_remaining'], 2) }} ج.م</td>
        </tr>
    </tbody>
</table>
