@props([
    'students',
    'showRegNumber' => false,
    'showPhone' => false,
    'groupTitle' => null,
    'startIndex' => 1,
    'compact' => false,
])

@php
    $colspan = 4 + ($showRegNumber ? 1 : 0) + ($showPhone ? 1 : 0);
@endphp

<table class="table-roster {{ $compact ? 'is-compact' : '' }}">
    <thead>
        @if($groupTitle)
            <tr>
                <th colspan="{{ $colspan }}" class="group-header">{{ $groupTitle }}</th>
            </tr>
        @endif
        <tr>
            <th style="width: {{ $compact ? '30px' : '40px' }};">م</th>
            @if($showRegNumber)
                <th style="width: {{ $showPhone ? '72px' : '92px' }};">رقم القيد</th>
            @endif
            <th style="text-align: right; padding-right: {{ $compact ? '10px' : '14px' }};">اسم التلميذ</th>
            <th style="width: {{ $compact ? '52px' : ($showPhone ? '64px' : '86px') }};">الديانة</th>
            <th style="width: {{ $compact ? '58px' : ($showPhone ? '68px' : '86px') }};">حالة القيد</th>
            @if($showPhone)
                <th style="width: 150px;">تليفون ولي الامر</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse($students as $index => $student)
            <tr>
                <td>{{ $startIndex + $index }}</td>
                @if($showRegNumber)
                    <td>{{ $student['reg_number'] ?: '—' }}</td>
                @endif
                <td class="student-name">{{ $student['name_in_arabic'] }}</td>
                <td>{{ $student['religion'] ?: '—' }}</td>
                <td>{{ $student['status'] ?: '—' }}</td>
                @if($showPhone)
                    <td class="phone-cell">{{ $student['guardian_phone'] ?: '—' }}</td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="{{ $colspan }}" class="empty-row">
                    لا يوجد طلاب في هذا الفصل
                </td>
            </tr>
        @endforelse
    </tbody>
</table>
