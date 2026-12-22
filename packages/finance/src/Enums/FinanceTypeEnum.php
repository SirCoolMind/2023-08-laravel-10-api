<?php

namespace HafizRuslan\Finance\Enums;

enum FinanceTypeEnum: string
{
    case INCOME = 'INCOME';
    case EXPENSE = 'EXPENSE';

    public function label(): string
    {
        return match ($this) {
            self::INCOME  => 'Income',
            self::EXPENSE => 'Expense',
        };
    }
}
