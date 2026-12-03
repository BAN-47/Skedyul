<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoCodeSymbols implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            return;
        }

        if (strpbrk($value, '<>[]{}()/\\;:\'"`|&=*$%^~?') !== false) {
            $fail('Code symbols and brackets are not allowed. Remove < > [ ] { } and any other code-related symbols.');
        }
    }
}
