<?php

namespace App\Http\Requests\User;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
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
            'email' => ['required', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)->letters()->symbols(), 'confirmed'],
            'name' => ['required', 'string'],
            'role' => ['required', 'exists:roles,name'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم المستخدم',
        ];
    }
}
