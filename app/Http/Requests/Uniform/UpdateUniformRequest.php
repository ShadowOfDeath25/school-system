<?php

namespace App\Http\Requests\Uniform;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUniformRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['string'],
            'size' => ['string'],
            'academic_year' => ['string', 'exists:academic_years,name'],
            'imported_quantity' => ['integer'],
            'available_quantity' => ['integer'],
            'sell_price' => ['numeric', 'min:1'],
            'buy_price' => ['numeric', 'min:1'],
            'piece' => ['string'],
            'level' => ['string', 'in:ابتدائي,اعدادي,رياض أطفال'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'نوع الزي',
        ];
    }
}
