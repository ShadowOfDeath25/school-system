<x-styles/>

<x-pdf-header>
    <h3>{{ $title }}</h3>
</x-pdf-header>

<div class="classroom-data">
    <h4>{{ $parent->name }}</h4>
    <div>
        <span><strong>الرقم القومي: </strong> {{ $parent->nid }}</span>
        |
        <span><strong>رقم الهاتف: </strong> {{ $parent->phone_number ?? '—' }}</span>
    </div>
</div>

@foreach($children as $child)
    <div class="classroom-data">
        <h4>
            {{ $child['name'] }}
            @if($child['withdrawn'])
                <span style="color: #b00; font-size: 12px;">(منسحب)</span>
            @endif
        </h4>
        <div>
            <span><strong>الصف: </strong> {{ $child['grade'] ?? '—' }}</span>
            |
            <span><strong>الفصل: </strong> {{ $child['classroom'] ?? '—' }}</span>
        </div>
    </div>
    <table class="table table-bordered pdf-portrait-table compact">
        <thead>
            <tr>
                <th>نوع المصروف</th>
                <th>المطلوب</th>
                <th>المدفوع</th>
                <th>اعفائات</th>
                <th>المتبقي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($child['lines'] as $line)
                <tr>
                    <td>{{ $line['type'] }}</td>
                    <td>{{ number_format($line['required'], 2) }}</td>
                    <td>{{ number_format($line['paid'], 2) }}</td>
                    <td>{{ number_format($line['exemptions'], 2) }}</td>
                    <td>{{ number_format($line['remaining'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="text-align: center;">لا توجد مصروفات</td>
                </tr>
            @endforelse
            <tr style="background-color: #f8f9fa; font-weight: bold;">
                <td>إجمالي الطالب</td>
                <td>{{ number_format($child['total']['required'], 2) }}</td>
                <td>{{ number_format($child['total']['paid'], 2) }}</td>
                <td>{{ number_format($child['total']['exemptions'], 2) }}</td>
                <td>{{ number_format($child['total']['remaining'], 2) }}</td>
            </tr>
        </tbody>
    </table>

    @if(!empty($child['installment_plan']))
        <div style="margin-top: 10px;">
            <h5 style="margin-bottom: 4px;">
                جدول الأقساط ({{ $child['installment_plan']['schedule_type_label'] }})
                @if($child['installment_plan']['is_paused'])
                    <span style="color: #b00; font-size: 11px;">(خطة متوقفة — طالب غير مقيد حالياً)</span>
                @endif
            </h5>
            <table class="table table-bordered pdf-portrait-table compact">
                <thead>
                    <tr>
                        <th>رقم القسط</th>
                        <th>تاريخ الاستحقاق</th>
                        <th>المطلوب</th>
                        <th>المدفوع</th>
                        <th>المتبقي</th>
                        <th>الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($child['installment_plan']['installments'] as $inst)
                        <tr>
                            <td>{{ $inst['sequence'] }}</td>
                            <td>{{ $inst['due_date'] }}</td>
                            <td>{{ number_format($inst['amount'], 2) }}</td>
                            <td>{{ number_format($inst['paid'], 2) }}</td>
                            <td>{{ number_format($inst['remaining'], 2) }}</td>
                            <td>{{ $inst['status_label'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if(!$loop->last)
        <div style="page-break-after: always;"></div>
    @endif
@endforeach

@if(count($children) > 1)
    <table class="table table-bordered pdf-portrait-table compact">
        <thead>
            <tr>
                <th colspan="4" style="text-align: center;">الإجمالي العام</th>
            </tr>
            <tr>
                <th>المطلوب</th>
                <th>المدفوع</th>
                <th>اعفائات</th>
                <th>المتبقي</th>
            </tr>
        </thead>
        <tbody>
            <tr style="font-weight: bold;">
                <td>{{ number_format($total['required'], 2) }} ج.م</td>
                <td>{{ number_format($total['paid'], 2) }} ج.م</td>
                <td>{{ number_format($total['exemptions'], 2) }} ج.م</td>
                <td>{{ number_format($total['remaining'], 2) }} ج.م</td>
            </tr>
        </tbody>
    </table>
@endif
