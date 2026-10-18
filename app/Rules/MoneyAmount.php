<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A positive money amount, accepting thousand separators ("1,234.50").
 */
class MoneyAmount implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $cents = Money::toCents($value);

        if ($cents === null) {
            $fail(__('The :attribute must be a valid amount.'));

            return;
        }

        if ($cents <= 0) {
            $fail(__('The :attribute must be greater than zero.'));
        }
    }
}
