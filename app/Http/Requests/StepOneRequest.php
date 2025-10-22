<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StepOneRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'sponsor' => 'required|numeric|exists:users,id',
            'placement' => 'required|numeric|exists:users,id',
            'leg' => 'required|in:left,right',
            'plan' => 'required|integer',
        ];
    }

    public function messages()
    {
        return [
            'sponsor.required' => 'Sponsor is required.',
            'sponsor.numeric' => 'Sponsor must be a number.',
            'sponsor.exists' => 'Sponsor must be a valid user',
            'placement.required' => 'Placement is required.',
            'placement.numeric' => 'Placement must be a number.',
            'placement.exists' => 'Placement must be a valid user',
            'leg.required' => 'Leg is required.',
            'leg.in' => 'Leg must be either left or right.',
            'plan.required' => 'plan is required.',
            'plan.numeric' => 'plan must be a number.',
        ];
    }
}