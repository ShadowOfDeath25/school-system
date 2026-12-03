@props([
    'item',
])

<table class="table-roster stats-table">
    <thead>
        <tr>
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
    </thead>
    <tbody>
        <tr class="summary-row">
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
    </tbody>
</table>
