<?php

namespace App\Http\Requests\User;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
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
            'name' => ['string'],
            'email' => ['email', Rule::unique('users')->ignore($this->route('user'))],
            'password' => ['string', Password::min(8)->letters()->symbols(), 'confirmed'],
            'role' => ['exists:roles,name'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم المستخدم',
        ];
    }
}
