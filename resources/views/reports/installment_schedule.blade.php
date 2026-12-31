<x-styles/>

<x-pdf-header>
    <h3>{{ $title }}</h3>
</x-pdf-header>

<div class="classroom-data">
    <h4>{{ $student->full_name }}
        @if(($plan['status'] ?? null) === 'cancelled')
            <span style="color: #b00; font-size: 12px;">(خطة ملغاة)</span>
        @elseif($plan['is_paused'])
            <span style="color: #b00; font-size: 12px;">({{ $student->withdrawn ? 'منسحب' : 'محول' }})</span>
        @endif
    </h4>
    <div>
        <span><strong>رقم القيد:</strong> {{ $student->reg_number ?? '—' }}</span>
        |
        <span><strong>الرقم القومي:</strong> {{ $student->nid ?? '—' }}</span>
        |
        <span><strong>الصف:</strong> {{ $student->classroom?->grade ?? $student->grade ?? '—' }}</span>
        |
        <span><strong>الفصل:</strong> {{ $student->classroom?->name ?? '—' }}</span>
        |
        <span><strong>العام الدراسي:</strong> {{ $academicYear }}</span>
    </div>
    <div style="margin-top: 4px;">
        <span><strong>ولي الأمر:</strong> {{ $guardian?->name ?? '—' }}</span>
        |
        <span><strong>رقم الهاتف:</strong> {{ $phones }}</span>
    </div>
</div>

<table class="table table-bordered pdf-portrait-table compact" style="margin-top: 10px;">
    <thead>
        <tr>
            <th>إجمالي المطلوب</th>
            <th>الإعفاءات</th>
            <th>المقدم</th>
            <th>إجمالي المجدول</th>
            <th>نظام السداد</th>
            <th>فترة السماح</th>
            <th>المتبقي الحالي</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ number_format((float) ($payments['total']['required'] ?? 0), 2) }}</td>
            <td>{{ number_format((float) ($payments['total']['exemption'] ?? 0), 2) }}</td>
            <td>{{ number_format((float) $plan['down_payment_amount'], 2) }}</td>
            <td>{{ number_format((float) $plan['total_scheduled_amount'], 2) }}</td>
            <td>{{ $plan['schedule_type_label'] }}</td>
            <td>{{ $plan['grace_days'] }} يوم</td>
            <td><strong>{{ number_format((float) $actualRemaining, 2) }} ج.م</strong></td>
        </tr>
    </tbody>
</table>

<h4 style="margin-top: 14px; margin-bottom: 6px;">جدول الأقساط</h4>
<table class="table table-bordered pdf-portrait-table compact">
    <thead>
        <tr>
            <th>م</th>
            <th>تاريخ الاستحقاق</th>
            <th>قيمة القسط</th>
            <th>المدفوع</th>
            <th>المتبقي</th>
            <th>الحالة</th>
            <th>ملاحظات</th>
        </tr>
    </thead>
    <tbody>
        @foreach($plan['installments'] as $row)
            <tr>
                <td>{{ $row['sequence'] }}</td>
                <td>{{ $row['due_date'] }}</td>
                <td>{{ number_format((float) $row['amount'], 2) }}</td>
                <td>{{ number_format((float) $row['paid_amount'], 2) }}</td>
                <td>{{ number_format((float) $row['remaining'], 2) }}</td>
                <td>{{ $row['status_label'] }}</td>
                <td>{{ $row['notes'] ?? '—' }}</td>
            </tr>
        @endforeach
        <tr style="background-color: #f8f9fa; font-weight: bold;">
            <td colspan="2">الإجمالي</td>
            <td>{{ number_format((float) $plan['total_scheduled_amount'], 2) }}</td>
            <td>{{ number_format((float) collect($plan['installments'])->sum('paid_amount'), 2) }}</td>
            <td>{{ number_format((float) $plan['scheduled_unpaid'], 2) }} ج.م</td>
            <td colspan="2"></td>
        </tr>
    </tbody>
</table>

<div style="margin-top: 14px; border: 1px solid #333; padding: 10px; font-size: 12px; line-height: 1.8;">
    <strong>إقرار والتزام:</strong>
    أقر أنا ولي أمر التلميذ/ة المذكور أعلاه بموافقتي على جدول سداد الأقساط الموضح أعلاه، والتزامي بسداد كل قسط في موعد استحقاقه المحدد (مع مراعاة فترة السماح المذكورة إن وجدت). ويُعد أي تعديل لاحق في الرسوم الدراسية أو المشتريات الإضافية أو الإعفاءات خاضعاً لإعادة التسوية بالاتفاق مع إدارة الحسابات.
    @if(!empty($plan['notes']))
        <div style="margin-top: 6px;"><strong>ملاحظات إضافية:</strong> {{ $plan['notes'] }}</div>
    @endif
</div>

<table style="width: 100%; margin-top: 30px; border: none; text-align: center; font-size: 13px;">
    <tr>
        <td style="width: 50%; border: none;">
            <div><strong>توقيع ولي الأمر</strong></div>
            <div style="margin-top: 26px;">............................................</div>
            <div style="margin-top: 8px;">التاريخ: {{ now(\App\Services\Installment\InstallmentScheduleGenerator::BUSINESS_TIMEZONE)->toDateString() }}</div>
        </td>
        <td style="width: 50%; border: none;">
            <div><strong>توقيع مسؤول الحسابات</strong></div>
            <div style="margin-top: 26px;">............................................</div>
            <div style="margin-top: 8px;">التاريخ: {{ now(\App\Services\Installment\InstallmentScheduleGenerator::BUSINESS_TIMEZONE)->toDateString() }}</div>
        </td>
    </tr>
</table>
