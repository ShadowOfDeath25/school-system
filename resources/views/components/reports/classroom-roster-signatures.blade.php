@props([
    'classroom',
    'includeLeader' => true,
])

<table class="table-roster signatures-table {{ $includeLeader ? '' : 'signatures-compact' }}">
    <thead>
        <tr>
            @if($includeLeader)
                <th>رائد الفصل</th>
            @endif
            <th>شئون الطلبة</th>
            <th>مدير المدرسة</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            @if($includeLeader)
                <td>{{ $classroom->leader ?: '' }}</td>
            @endif
            <td>&nbsp;</td>
            <td>&nbsp;</td>
        </tr>
    </tbody>
</table>
