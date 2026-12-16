<?php

declare(strict_types=1);

namespace App\Finance\Enums;

enum ExpenseStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Voided = 'voided';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::Paid => 'Paid',
            self::Voided => 'Voided',
            self::Reversed => 'Reversed',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Unpaid || $this === self::Paid;
    }
}
