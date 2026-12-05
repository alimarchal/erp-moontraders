<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        // A supplier-scoped user may only update their own supplier's products. Checked here, before
        // validation, so another supplier's product never reaches the validation rules.
        $isScoped = $user->is_super_admin !== 'Yes' && ! $user->hasRole('super-admin') && ! $user->hasRole('admin') && $user->supplier_id;
        $product = $this->route('product');

        return ! $isScoped || ! $product instanceof Product || (int) $product->supplier_id === (int) $user->supplier_id;
    }

    /**
     * Prepare data before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'product_code' => $this->product_code ? strtoupper(trim((string) $this->product_code)) : null,
            'product_name' => $this->product_name ? trim((string) $this->product_name) : null,
            'barcode' => $this->barcode ? trim((string) $this->barcode) : null,
            'brand' => $this->brand ? trim((string) $this->brand) : null,
            'pack_size' => $this->pack_size ? trim((string) $this->pack_size) : null,
            'valuation_method' => $this->valuation_method ? strtoupper(trim((string) $this->valuation_method)) : null,
            'description' => $this->description ? trim((string) $this->description) : null,
            'is_active' => $this->boolean('is_active'),
            'is_powder' => $this->boolean('is_powder'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $productId = optional($this->route('product'))->id;

        return [
            'product_code' => ['required', 'string', 'max:191', Rule::unique('products', 'product_code')->ignore($productId)],
            'product_name' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'uom_id' => ['required', 'exists:uoms,id'],
            'sales_uom_id' => ['nullable', 'exists:uoms,id'],
            'uom_conversion_factor' => ['nullable', 'numeric', 'min:0.001', 'max:999999'],
            'pieces_per_carton' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'units_per_piece' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'pack_size' => ['nullable', 'string', 'max:120'],
            'barcode' => ['nullable', 'string', 'max:191', Rule::unique('products', 'barcode')->ignore($productId)],
            'brand' => ['nullable', 'string', 'max:120'],
            'valuation_method' => ['required', Rule::in(Product::VALUATION_METHODS)],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'unit_sell_price' => ['nullable', 'numeric', 'min:0'],
            'domestic_selling_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'expiry_price' => ['nullable', 'numeric', 'min:0'],
            'is_powder' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
