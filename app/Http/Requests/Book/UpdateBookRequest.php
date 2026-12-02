<?php

namespace App\Http\Requests\Book;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBookRequest extends FormRequest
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
            'academic_year' => ['exists:academic_years,name'],
            'imported_quantity' => ['integer'],
            'available_quantity' => ['integer', 'lte:imported_quantity', 'min:1'],
            'semester' => ['string'],
            'price' => ['numeric'],
            'buy_price' => ['numeric'],
            'level' => ['string'],
            'subject_id' => ['sometimes', 'integer', 'exists:subjects,id'],
            'grade' => ['integer'],
            'type' => ['string', 'unique:books,type'],
            'language' => ['string', 'in:لغات,عربي'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'نوع الكتاب',
        ];
    }
}
