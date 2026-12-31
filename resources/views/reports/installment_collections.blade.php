<x-styles/>

<x-pdf-header>
    <h3>{{ $title }}</h3>
</x-pdf-header>

<div class="classroom-data">
    <div>
        <span><strong>العام الدراسي:</strong> {{ $academic_year }}</span>
        |
        <span><strong>الفئة:</strong> {{ $bucket_label }}</span>
        |
        <span><strong>حتى تاريخ:</strong> {{ $as_of }}</span>
        |
        <span><strong>عدد الأقساط:</strong> {{ count($rows) }}</span>
    </div>
</div>

<table class="table table-bordered pdf-landscape-table compact" style="margin-top: 10px;">
    <thead>
        <tr>
            <th>م</th>
            <th>رقم القيد</th>
            <th>اسم الطالب</th>
            <th>الفصل</th>
            <th>تليفون ولي الأمر</th>
            <th>رقم القسط</th>
            <th>تاريخ الاستحقاق</th>
            <th>قيمة القسط</th>
            <th>المدفوع</th>
            <th>المتبقي</th>
            <th>الحالة</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $row['reg_number'] ?? '—' }}</td>
                <td>
                    {{ $row['student_name'] }}
                    @if($row['is_paused'])
                        <span style="color: #b00; font-size: 11px;">({{ $row['withdrawn'] ? 'منسحب' : 'محول' }})</span>
                    @endif
                </td>
                <td>{{ $row['classroom_display'] ?? (trim(($row['classroom'] ?? '') . ' ' . ($row['level'] ?? '')) ?: '—') }}</td>
                <td>{{ $row['parent_phones'] }}</td>
                <td>{{ $row['sequence'] }}</td>
                <td>{{ $row['due_date'] }}</td>
                <td>{{ number_format((float) $row['amount'], 2) }}</td>
                <td>{{ number_format((float) $row['paid_amount'], 2) }}</td>
                <td>{{ number_format((float) $row['remaining'], 2) }}</td>
                <td>{{ $row['status_label'] }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="11" style="text-align: center;">لا توجد أقساط مطابقة للبحث</td>
            </tr>
        @endforelse
        <tr style="background-color: #f8f9fa; font-weight: bold;">
            <td colspan="9" style="text-align: center;">إجمالي المتبقي</td>
            <td colspan="2" style="text-align: center;">{{ number_format((float) $total_remaining, 2) }} ج.م</td>
        </tr>
    </tbody>
</table>
