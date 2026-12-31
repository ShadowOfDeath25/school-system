<table class="table">
@foreach($classrooms as $classroom)
    @php
        $i = 1;
        $totalOverdue = 0;
        foreach ($classroom['students'] as $c) {
            foreach ($c as $s) {
                $totalOverdue += (float) $s->overdue_amount;
            }
        }
    @endphp
    <thead>
        <tr>
            <td colspan="4" data-type="s" style="font-weight: bold; background-color: #e0e0e0;">
                الفصل: {{ $classroom['classroom']->name ?? 'الغير مقيدون' }} | العام الدراسي: {{ $classroom['classroom']->academic_year ?? 'N/A' }}
            </td>
            <td colspan="{{ request()->boolean('show_notes') ? 6 : 5 }}" data-type="s" style="font-weight: bold; background-color: #e0e0e0;">
                {{ $title }}
            </td>
        </tr>
        <tr>
            <th style="font-weight:bold; background-color:#d0d0d0;">م</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">رقم القيد</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">الاسم</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">إجمالي الخطة</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المدفوع</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">عدد المتأخرة</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">أقدم استحقاق</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المتأخر</th>
            <th style="font-weight:bold; background-color:#d0d0d0;">المحمول</th>
            @if(request()->boolean('show_notes'))
                <th style="font-weight:bold; background-color:#d0d0d0;">علامة مميزة</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach($classroom['students'] as $chunk)
            @foreach($chunk as $student)
                <tr>
                    <td>{{ $i++ }}</td>
                    <td data-type="s" style="text-align: center;">{{ $student->reg_number }}</td>
                    <td data-type="s">
                        {{ $student->full_name }}
                        @if($student->withdrawn || $student->transferred_out)
                            ({{ $student->withdrawn ? 'مسحوب ملفه' : 'محول' }})
                        @endif
                    </td>
                    <td>{{ $student->plan_total }}</td>
                    <td>{{ $student->plan_paid }}</td>
                    <td>{{ $student->overdue_count }}</td>
                    <td>{{ $student->oldest_overdue_date }}</td>
                    <td>{{ $student->overdue_amount }}</td>
                    <td data-type="s" style="text-align: center;">{{ $student->parentPhonesDisplay('غير مسجل') }}</td>
                    @if(request()->boolean('show_notes'))
                        <td data-type="s">{{ $student->note ?? 'لا يوجد' }}</td>
                    @endif
                </tr>
            @endforeach
        @endforeach
    </tbody>
    <tfoot>
        <tr style="background-color: #f8f9fa; font-weight: bold;">
            <td colspan="7" style="text-align: center;">إجمالي المتأخر للفصل</td>
            <td colspan="{{ request()->boolean('show_notes') ? 3 : 2 }}" style="text-align: center;">{{ $totalOverdue }}</td>
        </tr>
    </tfoot>
@endforeach
</table>
