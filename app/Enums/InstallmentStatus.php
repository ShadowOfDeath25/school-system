<?php

namespace App\Enums;

enum InstallmentStatus: string
{
    case Paid = 'paid';
    case Overdue = 'overdue';
    case DueToday = 'due_today';
    case WithinGrace = 'within_grace';
    case Partial = 'partial';
    case Upcoming = 'upcoming';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'مسدد',
            self::Overdue => 'متأخر',
            self::DueToday => 'مستحق اليوم',
            self::WithinGrace => 'ضمن فترة السماح',
            self::Partial => 'مسدد جزئياً',
            self::Upcoming => 'قادم',
        };
    }
}
