<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StepFourRequest extends FormRequest
{
   public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'products'    => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity'   => 'required|integer|min:1'
        ];
    }

    public function messages()
    {
        return [
            'products.required' => 'Please select at least one product.',
            'products.array'    => 'Invalid products format.',
            'products.min'      => 'Please select at least one product.',
            'products.*.product_id.required' => 'Product ID is required.',
            'products.*.product_id.exists'   => 'Selected product does not exist.',
            'products.*.quantity.required'   => 'Quantity is required.',
            'products.*.quantity.integer'    => 'Quantity must be an integer.',
            'products.*.quantity.min'        => 'Quantity must be at least 1.'
        ];
    }
}
