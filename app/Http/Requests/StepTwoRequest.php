<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StepTwoRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'date_of_birth' => [
                'required',
                'date',
                function ($attribute, $value, $fail) {
                    $today = now()->format('Y-m-d');

                    if ($value >= $today) {
                        $fail('Date of birth cannot be today or a future date.');
                    }
                },
            ],
            'gender' => 'required|in:male,female',
            'country' => 'required|string',
            'state' => 'required|string',
            'city' => 'required|string',
            'mobile' => 'required|string',
            'email' => 'required|email|unique:users,email',
            'stockist' => 'required|integer',
        ];
    }

    public function messages()
    {
        return [
            'first_name.required' => 'First name is required.',
            'last_name.required' => 'Last name is required.',
            'gender.required' => 'Gender is required.',
            'country.required' => 'Country is required.',
            'state.required' => 'State is required.',
            'city.required' => 'City is required.',
            'email.required' => 'Email is required.',
            'email.email' => 'Email must be a valid email address.',
            'email.unique' => 'This email is already taken.',
            'mobile.required' => 'Mobile number is required.',
            'date_of_birth.required' => 'Date of birth is required.',
            'date_of_birth.date' => 'Date of birth must be a valid date.',
            'stockist.required' => 'Stockist is required.',
            'stockist.integer' => 'Stockist must be an integer.',
        ];
    }
}
