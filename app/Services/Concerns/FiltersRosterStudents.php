<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

trait FiltersRosterStudents
{
    /**
     * Apply common active-student filters and sorting to a Student query/relation.
     */
    protected function applyStudentFilters(
        Builder|Relation $query,
        ?string $status = null,
        ?string $religion = null,
        ?string $gender = null,
        ?string $noteFilter = null,
        ?string $sorting = null,
    ): void {
        $query->with(['parents', 'guardian'])
            ->where(function ($q) {
                $q->where('withdrawn', false)->orWhereNull('withdrawn');
            })
            ->where(function ($q) {
                $q->where('transferred_out', false)->orWhereNull('transferred_out');
            })
            ->where(function ($q) {
                $q->where('status', '!=', 'متخرج')->orWhereNull('status');
            })
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($religion, fn ($q) => $q->where('religion', $religion))
            ->when($gender, fn ($q) => $q->where('gender', $gender))
            ->when($noteFilter, function ($q) use ($noteFilter) {
                if ($noteFilter === 'لا يوجد') {
                    $q->where(fn ($sub) => $sub->whereNull('note')->orWhere('note', ''));
                } else {
                    $q->where('note', $noteFilter);
                }
            });

        if ($sorting === 'maleFirst') {
            $query->orderBy('gender', 'asc')->orderBy('name_in_arabic', 'asc');
        } elseif ($sorting === 'femaleFirst') {
            $query->orderBy('gender', 'desc')->orderBy('name_in_arabic', 'asc');
        } else {
            $query->orderBy('name_in_arabic', 'asc');
        }
    }

    protected function levelOrderSql(string $column = 'level'): string
    {
        return "CASE
            WHEN {$column} = 'رياض أطفال' THEN 1
            WHEN {$column} = 'ابتدائي' THEN 2
            WHEN {$column} = 'اعدادي' THEN 3
            ELSE 4
        END";
    }
}
