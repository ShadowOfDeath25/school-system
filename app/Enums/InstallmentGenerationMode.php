<?php

namespace App\Enums;

enum InstallmentGenerationMode: string
{
    case Count = 'count';
    case FixedAmount = 'fixed_amount';

    public function label(): string
    {
        return match ($this) {
            self::Count => 'حسب عدد الأقساط',
            self::FixedAmount => 'حسب قيمة القسط الثابتة',
        };
    }
}
