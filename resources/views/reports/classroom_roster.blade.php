@php
    $template = $template ?? 'official';
@endphp

<x-styles/>
<style>
    .classroom-header-box {
        margin-top: 12px;
        margin-bottom: 10px;
        padding: 8px 14px;
        background-color: #f3f4f6;
        border: 1px solid #d1d5db;
        border-radius: 4px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .classroom-header-box h3 {
        margin: 0;
        font-size: 15px;
        font-weight: bold;
        white-space: nowrap;
    }
    .classroom-meta {
        font-size: 11.5px;
        color: #374151;
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        justify-content: flex-end;
    }
    .table-roster {
        width: 100%;
        border-collapse: collapse;
        margin-top: 6px;
        margin-bottom: 8px;
        font-size: 12px;
    }
    .table-roster thead {
        display: table-header-group;
    }
    .table-roster tr {
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .table-roster th, .table-roster td {
        border: 1px solid #374151;
        padding: 5px 8px;
        text-align: center;
    }
    .table-roster th {
        background-color: #e5e7eb;
        font-weight: bold;
        color: #111827;
    }
    .table-roster th.group-header {
        background-color: #d1d5db;
        font-size: 12.5px;
    }
    .table-roster td {
        background-color: #ffffff;
        color: #111827;
        line-height: 1.3;
    }
    .table-roster td.student-name {
        text-align: right;
        font-weight: 500;
        padding-right: 12px;
    }
    .table-roster td.phone-cell {
        font-size: 10px;
        line-height: 1.25;
        word-break: break-word;
    }
    .table-roster td.empty-row {
        padding: 12px;
        color: #6b7280;
    }

    .table-roster.is-compact {
        font-size: 10.5px;
    }
    .table-roster.is-compact th,
    .table-roster.is-compact td {
        padding: 3.5px 5px;
    }
    .table-roster.is-compact td.student-name {
        padding-right: 8px;
    }

    .two-col-wrap {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 10px;
    }
    .half-col {
        width: 49.2%;
    }
    .single-half-col {
        width: 49.2%;
    }

    .roster-footer-blocks {
        break-inside: avoid;
        page-break-inside: avoid;
        margin-top: 10px;
    }
    .stats-table {
        font-size: 11px;
        margin-bottom: 10px;
    }
    .stats-table th, .stats-table td {
        padding: 4px 5px;
    }
    .stats-table tr.summary-row td {
        background-color: #f8f9fa;
        font-weight: bold;
    }

    .signatures-table {
        font-size: 11.5px;
        margin-bottom: 0;
    }
    .signatures-table.signatures-compact {
        width: 72%;
        margin-inline: auto;
    }
    .signatures-table th {
        width: 33.33%;
        padding: 5px 8px;
    }
    .signatures-table.signatures-compact th {
        width: 50%;
    }
    .signatures-table td {
        height: 28px;
        padding: 6px 8px;
    }

    .page-break {
        page-break-after: always;
    }
</style>

@foreach($classrooms as $item)
    @if($template === 'simple')
        @if(!$loop->first)
            <div class="page-break"></div>
        @endif

        <x-pdf-header>
            <h3>{{ $title }}</h3>
        </x-pdf-header>

        <div class="classroom-header-box">
            <h3>الفصل: {{ $item['classroom']->name }}</h3>
            <div class="classroom-meta">
                <span><strong>العام الدراسي: </strong>{{ $item['classroom']->academic_year }}</span>
                <span><strong>المرحلة: </strong>{{ $item['classroom']->level }}</span>
                <span><strong>الصف: </strong>{{ $item['grade_label'] }}</span>
                <span><strong>عدد الطلاب: </strong>{{ $item['students_count'] }}</span>
            </div>
        </div>

        <table class="table-roster" style="font-size: 13px;">
            <thead>
                <tr>
                    <th style="width: 45px; padding: 8px 10px;">م</th>
                    <th style="width: 120px; padding: 8px 10px;">رقم القيد</th>
                    <th style="text-align: right; padding: 8px 14px 8px 10px;">اسم الطالب</th>
                    <th style="width: 100px; padding: 8px 10px;">الديانة</th>
                </tr>
            </thead>
            <tbody>
                @forelse($item['students'] as $index => $student)
                    <tr>
                        <td style="padding: 8px 10px;">{{ $index + 1 }}</td>
                        <td style="padding: 8px 10px;">{{ $student['reg_number'] ?: '—' }}</td>
                        <td class="student-name" style="padding: 8px 14px 8px 10px;">{{ $student['name_in_arabic'] }}</td>
                        <td style="padding: 8px 10px;">{{ $student['religion'] ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty-row" style="padding: 15px;">
                            لا يوجد طلاب في هذا الفصل
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @elseif($template === 'split_gender')
        @php
            $boys = $item['students']->where('raw_gender', 'male')->values();
            $girls = $item['students']->where('raw_gender', 'female')->values();
            $rowsPerPage = 26;
            $pageCount = max(1, (int) ceil(max($boys->count(), $girls->count()) / $rowsPerPage));
        @endphp

        @for($pageIndex = 0; $pageIndex < $pageCount; $pageIndex++)
            @if(!$loop->first || $pageIndex > 0)
                <div class="page-break"></div>
            @endif

            @php
                $boysSlice = $boys->slice($pageIndex * $rowsPerPage, $rowsPerPage)->values();
                $girlsSlice = $girls->slice($pageIndex * $rowsPerPage, $rowsPerPage)->values();
            @endphp

            <x-pdf-header>
                <h3>{{ $title }}</h3>
            </x-pdf-header>

            <x-reports.classroom-roster-meta :item="$item" :include-capacity="false" />

            <div class="two-col-wrap">
                <div class="half-col">
                    <x-reports.classroom-roster-table
                        :students="$boysSlice"
                        group-title="بنين"
                        :start-index="($pageIndex * $rowsPerPage) + 1"
                        :compact="true"
                    />
                </div>
                <div class="half-col">
                    <x-reports.classroom-roster-table
                        :students="$girlsSlice"
                        group-title="بنات"
                        :start-index="$boys->count() + ($pageIndex * $rowsPerPage) + 1"
                        :compact="true"
                    />
                </div>
            </div>

            @if($pageIndex === $pageCount - 1)
                <div class="roster-footer-blocks">
                    <x-reports.classroom-roster-stats :item="$item" />
                    <x-reports.classroom-roster-signatures :classroom="$item['classroom']" :include-leader="false" />
                </div>
            @endif
        @endfor
    @elseif($template === 'two_column')
        @php
            $perColumn = 25;
            $perPage = $perColumn * 2;
            $pages = $item['students']->isEmpty()
                ? collect([collect()])
                : $item['students']->chunk($perPage)->values();
        @endphp

        @foreach($pages as $pageIndex => $pageStudents)
            @if(!$loop->parent->first || !$loop->first)
                <div class="page-break"></div>
            @endif

            @php
                $pageItems = $pageStudents->values();
                $rightStudents = $pageItems->slice(0, $perColumn)->values();
                $leftStudents = $pageItems->slice($perColumn, $perColumn)->values();
                $baseOffset = $pageIndex * $perPage;
            @endphp

            <x-pdf-header>
                <h3>{{ $title }}</h3>
            </x-pdf-header>

            <x-reports.classroom-roster-meta :item="$item" :include-capacity="false" />

            @if($leftStudents->isEmpty())
                <div class="single-half-col">
                    <x-reports.classroom-roster-table
                        :students="$rightStudents"
                        :start-index="$baseOffset + 1"
                        :compact="true"
                    />
                </div>
            @else
                <div class="two-col-wrap">
                    <div class="half-col">
                        <x-reports.classroom-roster-table
                            :students="$rightStudents"
                            :start-index="$baseOffset + 1"
                            :compact="true"
                        />
                    </div>
                    <div class="half-col">
                        <x-reports.classroom-roster-table
                            :students="$leftStudents"
                            :start-index="$baseOffset + $perColumn + 1"
                            :compact="true"
                        />
                    </div>
                </div>
            @endif

            @if($loop->last)
                <div class="roster-footer-blocks">
                    <x-reports.classroom-roster-stats :item="$item" />
                    <x-reports.classroom-roster-signatures :classroom="$item['classroom']" :include-leader="false" />
                </div>
            @endif
        @endforeach
    @else
        @if(!$loop->first)
            <div class="page-break"></div>
        @endif

        <x-pdf-header>
            <h3>{{ $title }}</h3>
        </x-pdf-header>

        <x-reports.classroom-roster-meta :item="$item" :include-capacity="true" />

        <x-reports.classroom-roster-table
            :students="$item['students']"
            :show-reg-number="true"
            :show-phone="$template === 'official_phone'"
        />

        <div class="roster-footer-blocks">
            <x-reports.classroom-roster-stats :item="$item" />
            <x-reports.classroom-roster-signatures :classroom="$item['classroom']" :include-leader="true" />
        </div>
    @endif
@endforeach
