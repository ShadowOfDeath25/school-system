<x-styles/>

@foreach($classrooms as $classroom)
    @php $i = 1; @endphp
    @foreach($classroom['students'] as $chunk)
        <x-pdf-header>
            <h3>{{ $title }}</h3>
        </x-pdf-header>
        <div class="classroom-data">
            <h3>{{ $classroom['classroom']->name ?? 'الغير مقيدون' }}</h3>
            <div>
                <span><strong>العام الدراسي:</strong> {{ $classroom['classroom']->academic_year ?? 'N/A' }}</span>
                |
                <span><strong>الطاقة الاستيعابية:</strong> {{ $classroom['classroom']->max_capacity ?? 'N/A' }}</span>
                |
                <span><strong>الطاقة الفعلية:</strong> {{ $classroom['classroom']->students_count ?? 'N/A' }}</span>
            </div>
        </div>
        <table class="table table-bordered pdf-portrait-table compact">
            <thead>
                <tr>
                    <th>م</th>
                    <th>رقم القيد</th>
                    <th>الاسم</th>
                    <th>إجمالي الخطة</th>
                    <th>المدفوع</th>
                    <th>عدد المتأخرة</th>
                    <th>أقدم استحقاق</th>
                    <th>المتأخر</th>
                    <th>المحمول</th>
                    @if(request()->boolean('show_notes'))
                        <th>علامة مميزة</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach($chunk as $student)
                    <tr>
                        <td>{{ $i++ }}</td>
                        <td>{{ $student->reg_number }}</td>
                        <td>
                            {{ $student->full_name }}
                            @if($student->withdrawn || $student->transferred_out)
                                <span style="color:#b00;font-size:11px;">({{ $student->withdrawn ? 'منسحب' : 'محول' }})</span>
                            @endif
                        </td>
                        <td>{{ number_format((float) $student->plan_total, 2) }}</td>
                        <td>{{ number_format((float) $student->plan_paid, 2) }}</td>
                        <td>{{ $student->overdue_count }}</td>
                        <td>{{ $student->oldest_overdue_date }}</td>
                        <td><strong>{{ number_format((float) $student->overdue_amount, 2) }}</strong></td>
                        <td>{{ $student->parentPhonesDisplay('غير مسجل') }}</td>
                        @if(request()->boolean('show_notes'))
                            <td>{{ $student->note ?? 'لا يوجد' }}</td>
                        @endif
                    </tr>
                @endforeach
                @if($loop->last)
                    @php
                        $totalOverdue = 0;
                        foreach ($classroom['students'] as $c) {
                            foreach ($c as $s) {
                                $totalOverdue += (float) $s->overdue_amount;
                            }
                        }
                    @endphp
                    <tr style="background-color: #f8f9fa; font-weight: bold;">
                        <td colspan="7" style="text-align: center;">إجمالي الأقساط المتأخرة للفصل</td>
                        <td colspan="{{ request()->boolean('show_notes') ? 3 : 2 }}" style="text-align: center;">{{ number_format($totalOverdue, 2) }} ج.م</td>
                    </tr>
                @endif
            </tbody>
        </table>
        @if(!$loop->parent->last || !$loop->last)
            <div style="page-break-after: always;"></div>
        @endif
    @endforeach
@endforeach
