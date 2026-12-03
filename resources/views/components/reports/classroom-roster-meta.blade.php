@props([
    'item',
    'includeCapacity' => true,
])

@php
    $classroom = $item['classroom'];
@endphp

<div class="classroom-header-box">
    <h3>الفصل: <span style="unicode-bidi: plaintext;">{{ $classroom->name }}</span></h3>
    <div class="classroom-meta">
        <span><strong>العام الدراسي: </strong>{{ $classroom->academic_year }}</span>
        <span><strong>المرحلة: </strong>{{ $classroom->level }}</span>
        <span><strong>الفرقة: </strong>{{ $item['ordinal_grade'] }}</span>
        @if($includeCapacity)
            <span><strong>الطاقة الإستيعابية: </strong>{{ $classroom->max_capacity }}</span>
            <span><strong>الطاقة الفعلية: </strong>{{ $item['students_count'] }}</span>
        @else
            <span><strong>الطاقة الفعلية: </strong>{{ $item['students_count'] }}</span>
            <span><strong>رائد الفصل: </strong>{{ $classroom->leader ?: '—' }}</span>
        @endif
    </div>
</div>
