<?php

namespace App\Rules;

use App\Enums\DocumentType;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * An opening balance (OB) line posts only its opening balance, so a bottle security amount on it would move the
 * register's balance and the security still owed without ever leaving 2160. Bottle security goes on a BS line.
 * The document type is read beside the amount, so the rule also works for ticket payloads kept under `data.`.
 */
class BottleSecurityNotOnOpeningBalance implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    protected array $data = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $prefix = Str::contains($attribute, '.') ? Str::beforeLast($attribute, '.').'.' : '';
        $documentType = Arr::get($this->data, $prefix.'document_type');
        $isOpeningBalance = $documentType instanceof DocumentType
            ? $documentType === DocumentType::Ob
            : $documentType === DocumentType::Ob->value;

        if ($isOpeningBalance && is_numeric($value) && (float) $value != 0.0) {
            $fail('An opening balance line cannot carry bottle security. Enter it on a BS line instead.');
        }
    }
}
