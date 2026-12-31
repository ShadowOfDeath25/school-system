<x-styles/>

@foreach($classrooms as $classroom)
    @php
        $i = 1;
    @endphp
    @foreach($classroom['students'] as $chunk)
        <x-pdf-header>
            <h3>{{$title}}</h3>
        </x-pdf-header>
        <div class="classroom-data">
            <h3>{{ $classroom['classroom']->name ?? "الغير مقيدون"}}</h3>
            <div>
                <span>
                <strong>العام الدراسي: </strong> {{ $classroom['classroom']->academic_year ?? "N/A" }}
                </span>
                |
                <span>
                <strong>الطاقة الاستيعابية: </strong> {{ $classroom['classroom']->max_capacity ?? 'N/A' }}
                </span>
                |
                <span>
                <strong> الطاقة الفعلية:</strong> {{ $classroom['classroom']->students_count ?? "N/A" }}
                </span>
            </div>

        </div>
        <table class="table table-bordered pdf-portrait-table compact">
            <thead>
                <tr>
                    <th>م</th>
                    <th>رقم القيد</th>
                    <th>الاسم</th>
                    <th>قيمة المصروفات</th>
                    <th>المدفوع</th>
                    <th>اعفائات</th>
                    <th>المتبقي</th>
                    <th>المحمول</th>
                    @if(request()->boolean("show_notes"))
                        <th>علامة مميزة</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach($chunk as $student)
                    <tr>
                        <td>{{ $i++ }}</td>
                        <td>{{ $student->reg_number }}</td>
                        <td>{{ $student->full_name }}</td>
                        <td>{{ number_format(($student->total_sum ?? 0) + ($student->exemption_amount ?? 0), 2) }}</td>
                        <td>{{ number_format($student->paid_sum ?? 0, 2) }}</td>
                        <td>{{ number_format($student->exemption_amount ?? 0, 2) }}</td>
                        <td>{{ number_format($student->remaining_due ?? (($student->total_sum ?? 0) - ($student->paid_sum ?? 0)), 2) }}@if(!empty($student->is_installment_capped)) <span style="font-size:10px;color:#666;">(قسط مستحق)</span>@endif</td>
                        <td>
                            {{ $student->guardian?->phone_number ?? 'غير مسجل' }}
                        </td>
                        @if(request()->boolean("show_notes"))
                            <td>{{$student->note ?? "لا يوجد"}}</td>
                        @endif
                    </tr>
                @endforeach
                @if($loop->last)
                    @php
                        $totalRemaining = 0;
                        foreach($classroom['students'] as $c) {
                            foreach($c as $s) {
                                $totalRemaining += $s->remaining_due ?? (($s->total_sum ?? 0) - ($s->paid_sum ?? 0));
                            }
                        }
                    @endphp
                    <tr style="background-color: #f8f9fa; font-weight: bold;">
                        <td colspan="6" style="text-align: center;">إجمالي المتبقي للفصل</td>
                        <td colspan="{{ request()->boolean('show_notes') ? 3 : 2 }}" style="text-align: center;">{{ number_format($totalRemaining, 2) }} ج.م</td>

                    </tr>
                @endif
            </tbody>
        </table>

        @if(!$loop->parent->last || !$loop->last)
            <div style="page-break-after: always;"></div>
        @endif
    @endforeach
@endforeach
