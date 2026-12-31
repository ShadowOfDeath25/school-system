<?php

namespace App\Enums;

enum InstallmentScheduleType: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case PerSemester = 'per_semester';

    public function label(): string
    {
        return match ($this) {
            self::Weekly => 'أسبوعي',
            self::Monthly => 'شهري',
            self::PerSemester => 'فصلي (كل ترم)',
        };
    }
}
