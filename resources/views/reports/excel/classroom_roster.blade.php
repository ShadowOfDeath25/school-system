@php
    $template = $template ?? 'official';
@endphp

@if($template === 'simple')
    <table>
        <thead>
            <tr>
                <th colspan="4" style="font-weight: bold; background-color: #d0d0d0; text-align: center; font-size: 14px;">
                    {{ $title }} - العام الدراسي: {{ $academic_year }}
                </th>
            </tr>
        </thead>
        <tbody>
            @foreach($classrooms as $item)
                <tr>
                    <td colspan="4" style="font-weight: bold; background-color: #cfe2ff; text-align: right;">
                        الفصل: {{ $item['classroom']->name }}
                        | المرحلة: {{ $item['classroom']->level }}
                        | الصف: {{ $item['grade_label'] }}
                        | عدد الطلاب: {{ $item['students_count'] }}
                    </td>
                </tr>
                <tr style="font-weight: bold; background-color: #e0e0e0; text-align: center;">
                    <th>م</th>
                    <th>رقم القيد</th>
                    <th>اسم الطالب</th>
                    <th>الديانة</th>
                </tr>
                @forelse($item['students'] as $index => $student)
                    <tr>
                        <td style="text-align: center;">{{ $index + 1 }}</td>
                        <td style="text-align: center;">{{ $student['reg_number'] }}</td>
                        <td>{{ $student['name_in_arabic'] }}</td>
                        <td style="text-align: center;">{{ $student['religion'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="text-align: center;">
                            لا يوجد طلاب في هذا الفصل
                        </td>
                    </tr>
                @endforelse
                <tr>
                    <td colspan="4"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@else
    @php
        $colCount = match ($template) {
            'official_phone' => 6,
            'split_gender' => 8,
            'two_column' => 4,
            default => 5,
        };
    @endphp
    <table>
        <thead>
            <tr>
                <th colspan="{{ max($colCount, 9) }}" style="font-weight: bold; background-color: #d0d0d0; text-align: center; font-size: 14px;">
                    قائمة الفصل - العام الدراسي: {{ $academic_year }}
                </th>
            </tr>
        </thead>
        <tbody>
            @foreach($classrooms as $item)
                @php
                    $classroom = $item['classroom'];
                    $includeCapacity = in_array($template, ['official', 'official_phone'], true);
                @endphp
                <tr>
                    <td colspan="{{ max($colCount, 9) }}" style="font-weight: bold; background-color: #cfe2ff; text-align: right;">
                        رمز الفصل: {{ $classroom->name }}
                        | المرحلة: {{ $classroom->level }}
                        | الفرقة: {{ $item['ordinal_grade'] }}
                        @if($includeCapacity)
                            | الطاقة الإستيعابية: {{ $classroom->max_capacity }}
                        @else
                            | رائد الفصل: {{ $classroom->leader ?: '—' }}
                        @endif
                        | الطاقة الفعلية: {{ $item['students_count'] }}
                    </td>
                </tr>

                @if($template === 'split_gender')
                    @php
                        $boys = $item['students']->where('raw_gender', 'male')->values();
                        $girls = $item['students']->where('raw_gender', 'female')->values();
                        $maxRows = max($boys->count(), $girls->count());
                    @endphp
                    <tr style="font-weight: bold; background-color: #d1d5db; text-align: center;">
                        <th colspan="4">بنين</th>
                        <th colspan="4">بنات</th>
                    </tr>
                    <tr style="font-weight: bold; background-color: #e0e0e0; text-align: center;">
                        <th>م</th>
                        <th>اسم التلميذ</th>
                        <th>الديانة</th>
                        <th>حالة القيد</th>
                        <th>م</th>
                        <th>اسم التلميذ</th>
                        <th>الديانة</th>
                        <th>حالة القيد</th>
                    </tr>
                    @if($maxRows === 0)
                        <tr>
                            <td colspan="8" style="text-align: center;">لا يوجد طلاب في هذا الفصل</td>
                        </tr>
                    @else
                        @for($i = 0; $i < $maxRows; $i++)
                            @php
                                $boy = $boys->get($i);
                                $girl = $girls->get($i);
                            @endphp
                            <tr>
                                <td style="text-align: center;">{{ $boy ? $i + 1 : '' }}</td>
                                <td>{{ $boy['name_in_arabic'] ?? '' }}</td>
                                <td style="text-align: center;">{{ $boy['religion'] ?? '' }}</td>
                                <td style="text-align: center;">{{ $boy['status'] ?? '' }}</td>
                                <td style="text-align: center;">{{ $girl ? $boys->count() + $i + 1 : '' }}</td>
                                <td>{{ $girl['name_in_arabic'] ?? '' }}</td>
                                <td style="text-align: center;">{{ $girl['religion'] ?? '' }}</td>
                                <td style="text-align: center;">{{ $girl['status'] ?? '' }}</td>
                            </tr>
                        @endfor
                    @endif
                @else
                    <tr style="font-weight: bold; background-color: #e0e0e0; text-align: center;">
                        <th>م</th>
                        @if($includeCapacity)
                            <th>رقم القيد</th>
                        @endif
                        <th>اسم التلميذ</th>
                        <th>الديانة</th>
                        <th>حالة القيد</th>
                        @if($template === 'official_phone')
                            <th>تليفون ولي الامر</th>
                        @endif
                    </tr>
                    @forelse($item['students'] as $index => $student)
                        <tr>
                            <td style="text-align: center;">{{ $index + 1 }}</td>
                            @if($includeCapacity)
                                <td style="text-align: center;">{{ $student['reg_number'] }}</td>
                            @endif
                            <td>{{ $student['name_in_arabic'] }}</td>
                            <td style="text-align: center;">{{ $student['religion'] }}</td>
                            <td style="text-align: center;">{{ $student['status'] }}</td>
                            @if($template === 'official_phone')
                                <td data-type="s" style="text-align: center;">{{ $student['guardian_phone'] }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $colCount }}" style="text-align: center;">لا يوجد طلاب في هذا الفصل</td>
                        </tr>
                    @endforelse
                @endif

                <tr style="font-weight: bold; background-color: #e5e7eb; text-align: center;">
                    <th>الطاقة الفعلية</th>
                    <th>بنين</th>
                    <th>بنات</th>
                    <th>مسلم</th>
                    <th>مسيحي</th>
                    <th>بنون مسلمون</th>
                    <th>بنات مسلمات</th>
                    <th>بنون مسيحيون</th>
                    <th>بنات مسيحيات</th>
                </tr>
                <tr style="text-align: center;">
                    <td>{{ $item['students_count'] }}</td>
                    <td>{{ $item['male_count'] }}</td>
                    <td>{{ $item['female_count'] }}</td>
                    <td>{{ $item['muslim_count'] }}</td>
                    <td>{{ $item['christian_count'] }}</td>
                    <td>{{ $item['male_muslim_count'] }}</td>
                    <td>{{ $item['female_muslim_count'] }}</td>
                    <td>{{ $item['male_christian_count'] }}</td>
                    <td>{{ $item['female_christian_count'] }}</td>
                </tr>
                <tr>
                    <td colspan="{{ max($colCount, 9) }}"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
