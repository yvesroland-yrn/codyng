<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $id = $this->route('product')?->id;

        return [
            'product_category_id' => [$required, 'exists:product_categories,id'],
            'reference' => [$required, 'string', 'max:40', Rule::unique('products', 'reference')->ignore($id)],
            'name' => [$required, 'string', 'max:160'],
            'image' => ['sometimes', 'nullable', 'image', 'max:4096'],
            'description' => ['sometimes', 'nullable', 'string'],
            'composition' => ['sometimes', 'nullable', 'string'],
            'format' => ['sometimes', 'nullable', 'string', 'max:80'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'is_available' => ['sometimes', 'boolean'],
            'selling_points' => ['sometimes', 'nullable', 'array', 'max:15'],
            'selling_points.*' => ['string', 'max:300'],
            'usage_instructions' => ['sometimes', 'nullable', 'string'],
            'official_source_url' => ['sometimes', 'nullable', 'url', 'max:255'],
        ];
    }
}
