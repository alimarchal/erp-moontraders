<?php

namespace App\Http\Requests;

use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'supplier_name' => $this->supplier_name ? trim((string) $this->supplier_name) : null,
            'short_name' => $this->short_name ? trim((string) $this->short_name) : null,
            'supplier_group' => $this->supplier_group ? trim((string) $this->supplier_group) : null,
            'supplier_type' => $this->supplier_type ? trim((string) $this->supplier_type) : null,
            'default_price_list' => $this->default_price_list ? trim((string) $this->default_price_list) : null,
            'print_language' => $this->print_language ? trim((string) $this->print_language) : null,
            'tax_id' => $this->tax_id ? trim((string) $this->tax_id) : null,
            'pan_number' => $this->pan_number ? trim((string) $this->pan_number) : null,
            'is_transporter' => $this->boolean('is_transporter'),
            'is_internal_supplier' => $this->boolean('is_internal_supplier'),
            'is_fmr_allowed' => $this->boolean('is_fmr_allowed'),
            'is_advance_tax_income' => $this->boolean('is_advance_tax_income'),
            'has_bottle_security' => $this->boolean('has_bottle_security'),
            'has_domestic_rate' => $this->boolean('has_domestic_rate'),
            'disabled' => $this->boolean('disabled'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('suppliers', 'supplier_name'),
            ],
            'short_name' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:120'],
            'supplier_group' => ['nullable', 'string', 'max:120'],
            'supplier_type' => ['nullable', 'string', 'max:120'],
            'is_transporter' => ['boolean'],
            'is_internal_supplier' => ['boolean'],
            'is_fmr_allowed' => ['boolean'],
            'is_advance_tax_income' => ['boolean'],
            'has_bottle_security' => ['boolean'],
            // A company that takes bottle security needs a rate above zero; otherwise the rate is optional.
            'bottle_security_rate' => $this->boolean('has_bottle_security')
                ? ['required', 'numeric', 'gt:0', 'max:9999999']
                : ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'has_domestic_rate' => ['boolean'],
            'qty_entry_mode' => ['nullable', Rule::in(['pieces', 'carton', 'invoice_totals'])],
            'grn_invoice_types' => ['nullable', 'array', 'max:10'],
            'grn_invoice_types.*.code' => ['nullable', 'string', 'max:20'],
            'grn_invoice_types.*.fmr_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'grn_line_columns' => ['nullable', 'array', 'max:'.count(Supplier::GRN_LINE_COLUMNS)],
            'grn_line_columns.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys(Supplier::GRN_LINE_COLUMNS))],
            'disabled' => ['boolean'],
            'default_currency_id' => ['nullable', 'exists:currencies,id'],
            'default_bank_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'default_price_list' => ['nullable', 'string', 'max:255'],
            'supplier_details' => ['nullable', 'string'],
            'website' => ['nullable', 'string', 'max:255', 'url'],
            'print_language' => ['nullable', 'string', 'max:100'],
            'supplier_primary_address' => ['nullable', 'string'],
            'supplier_primary_contact' => ['nullable', 'string'],
            'tax_id' => ['nullable', 'string', 'max:120'],
            'pan_number' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * Provide normalised validated payload.
     *
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null)
    {
        if ($key !== null) {
            return data_get($this->validated(), $key, $default);
        }

        $validated = parent::validated();

        $validated['is_transporter'] = (bool) ($validated['is_transporter'] ?? false);
        $validated['is_internal_supplier'] = (bool) ($validated['is_internal_supplier'] ?? false);
        $validated['is_fmr_allowed'] = (bool) ($validated['is_fmr_allowed'] ?? false);
        $validated['is_advance_tax_income'] = (bool) ($validated['is_advance_tax_income'] ?? false);
        $validated['has_bottle_security'] = (bool) ($validated['has_bottle_security'] ?? false);
        $validated['has_domestic_rate'] = (bool) ($validated['has_domestic_rate'] ?? false);
        // The rate stays on the form while the switch is off, so turning it back on needs no retyping.
        if (array_key_exists('bottle_security_rate', $validated)) {
            $validated['bottle_security_rate'] = (float) ($validated['bottle_security_rate'] ?? 0);
        }
        $validated['qty_entry_mode'] = $validated['qty_entry_mode'] ?? 'pieces';

        if (array_key_exists('grn_line_columns', $validated)) {
            // Only the order is kept: each section's columns in the order they were sent.
            $validated['grn_line_columns'] = $validated['grn_line_columns'] === null ? null : array_map(
                fn (array $column) => ['key' => $column['key']],
                Supplier::resolveGrnLineColumns(array_values($validated['grn_line_columns'])),
            );
        }
        if (array_key_exists('grn_invoice_types', $validated) || $validated['qty_entry_mode'] === 'invoice_totals') {
            // Rows with no code or no rate are dropped; codes are kept upper-case and once each.
            $types = Supplier::normalizeInvoiceTypes($validated['grn_invoice_types'] ?? []);
            $validated['grn_invoice_types'] = $types === [] ? null : $types;
        }
        $validated['disabled'] = (bool) ($validated['disabled'] ?? false);

        return $validated;
    }
}
