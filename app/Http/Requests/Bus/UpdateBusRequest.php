<?php

namespace App\Http\Requests\Bus;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBusRequest extends FormRequest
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
            'route' => [],
            'supervisor_name' => ['string'],
            'driver_name' => ['string'],
            'capacity' => ['integer'],
            'license_plate' => [Rule::unique('buses', 'license_plate')->ignore($this->route('bus'))],
        ];
    }

    public function attributes(): array
    {
        return [
            'capacity' => 'سعة الحافلة',
        ];
    }
}
